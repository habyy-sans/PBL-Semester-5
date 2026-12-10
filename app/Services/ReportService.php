<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\MenuProduk;
use App\Models\ResepMenu;
use App\Models\StockMovement;
use App\Models\StokCabang;
use App\Models\SuratJalan;
use App\Models\TransaksiPenjualan;
use App\Models\WasteLog;

/**
 * Service aggregate laporan bersama (dashboard manager, laporan cabang,
 * laporan admin) yang menghitung dari transaksi_penjualan + detail_transaksi
 * + resep_menu + waste_log + stock_movements.
 *
 * Semua metode menerima ?int $cabangId: null = seluruh cabang.
 */
class ReportService
{
    /** @var array<int, float>|null */
    private ?array $unitCosts = null;

    /** @var array<int, float>|null */
    private ?array $portionCosts = null;

    /**
     * Biaya per satuan dasar per bahan = harga_beli / isi_per_kemasan.
     *
     * @return array<int, float>
     */
    public function unitCosts(): array
    {
        if ($this->unitCosts !== null) {
            return $this->unitCosts;
        }

        return $this->unitCosts = BahanBaku::query()
            ->get(['bahan_id', 'harga_beli', 'isi_per_kemasan'])
            ->mapWithKeys(function ($bahan): array {
                $isi = (float) $bahan->isi_per_kemasan;

                return [
                    $bahan->bahan_id => (float) $bahan->harga_beli / ($isi > 0 ? $isi : 1.0),
                ];
            })
            ->all();
    }

    /**
     * HPP per porsi per varian menu = Σ (jumlah_bahan resep × biaya satuan).
     *
     * @return array<int, float>
     */
    public function portionCosts(): array
    {
        if ($this->portionCosts !== null) {
            return $this->portionCosts;
        }

        $unitCosts = $this->unitCosts();
        $costs = [];

        ResepMenu::query()
            ->get(['varian_id', 'bahan_id', 'jumlah_bahan'])
            ->each(function (ResepMenu $resep) use (&$costs, $unitCosts): void {
                $varianId = (int) $resep->varian_id;
                $costs[$varianId] = ($costs[$varianId] ?? 0.0)
                    + (float) $resep->jumlah_bahan * ($unitCosts[$resep->bahan_id] ?? 0.0);
            });

        return $this->portionCosts = $costs;
    }

    /**
     * Estimasi laba rugi per hari dari transaksi berhasil + waste.
     *
     * @return array<int, array{date: string, count: int, omzet: float, hpp: float, waste: float, waste_count: int, laba: float, margin: float}>
     */
    public function dailyProfit(
        ?int $cabangId,
        ?string $from = null,
        ?string $to = null
    ): array {
        $portionCosts = $this->portionCosts();
        $perHari = [];

        TransaksiPenjualan::query()
            ->select(['transaksi_id', 'cabang_id', 'tanggal'])
            ->where('status', 'berhasil')
            ->when(
                $cabangId !== null,
                fn ($query) => $query->where('cabang_id', $cabangId)
            )
            ->when(
                $from !== null,
                fn ($query) => $query->whereDate('tanggal', '>=', $from)
            )
            ->when(
                $to !== null,
                fn ($query) => $query->whereDate('tanggal', '<=', $to)
            )
            ->with(['detail:detail_id,transaksi_id,varian_id,qty,subtotal'])
            ->get()
            ->each(function ($trx) use (&$perHari, $portionCosts) {
                $date = $trx->tanggal->toDateString();

                $row = $perHari[$date] ?? [
                    'count' => 0,
                    'omzet' => 0.0,
                    'hpp' => 0.0,
                    'waste' => 0.0,
                    'waste_count' => 0,
                    'hpp_missing_qty' => 0,
                ];

                $omzet = 0.0;
                $hpp = 0.0;

                foreach ($trx->detail as $line) {
                    $omzet += (float) $line->subtotal;

                    if (array_key_exists($line->varian_id, $portionCosts)) {
                        $hpp += (int) $line->qty
                            * $portionCosts[$line->varian_id];
                    } else {
                        $row['hpp_missing_qty'] += (int) $line->qty;
                    }
                }

                $row['count']++;
                $row['omzet'] += $omzet;
                $row['hpp'] += $hpp;

                $perHari[$date] = $row;
            });

        $unitCosts = $this->unitCosts();

        WasteLog::query()
            ->when(
                $cabangId !== null,
                fn ($query) => $query->where('cabang_id', $cabangId)
            )
            ->when(
                $from !== null,
                fn ($query) => $query->whereDate('tanggal', '>=', $from)
            )
            ->when(
                $to !== null,
                fn ($query) => $query->whereDate('tanggal', '<=', $to)
            )
            ->get(['waste_id', 'bahan_id', 'qty', 'tanggal'])
            ->each(function ($waste) use (&$perHari, $unitCosts) {
                $date = $waste->tanggal->toDateString();

                $row = $perHari[$date] ?? [
                    'count' => 0,
                    'omzet' => 0.0,
                    'hpp' => 0.0,
                    'waste' => 0.0,
                    'waste_count' => 0,
                    'hpp_missing_qty' => 0,
                ];

                $row['waste'] += (float) $waste->qty
                    * ($unitCosts[$waste->bahan_id] ?? 0.0);

                $row['waste_count']++;

                $perHari[$date] = $row;
            });

        ksort($perHari);

        return collect($perHari)
            ->map(function ($row, $date) {
                $laba = $row['omzet'] - $row['hpp'] - $row['waste'];

                return [
                    'date' => $date,
                    'count' => $row['count'],
                    'omzet' => $row['omzet'],
                    'hpp' => $row['hpp'],
                    'waste' => $row['waste'],
                    'waste_count' => $row['waste_count'],
                    'hpp_missing_qty' => $row['hpp_missing_qty'],
                    'laba' => $laba,
                    'margin' => $row['omzet'] > 0
                        ? ($laba / $row['omzet']) * 100
                        : 0.0,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Penjualan per menu (dari detail transaksi + resep), diurutkan qty desc.
     *
     * @return array<int, array{menu_id: int, name: string, qty: int, omzet: float, hpp: float, laba: float}>
     */
    public function menuSales(
    ?int $cabangId,
    ?string $from = null,
    ?string $to = null
): array {
    $portionCosts = $this->portionCosts();

    $grouped = TransaksiPenjualan::query()
        ->select(['transaksi_id', 'cabang_id', 'tanggal'])
        ->where('status', 'berhasil')
        ->when(
            $cabangId !== null,
            fn ($query) => $query->where('cabang_id', $cabangId)
        )
        ->when(
            $from !== null,
            fn ($query) => $query->whereDate('tanggal', '>=', $from)
        )
        ->when(
            $to !== null,
            fn ($query) => $query->whereDate('tanggal', '<=', $to)
        )
        ->with(['detail.varian'])
        ->get()
        ->flatMap(fn ($trx) => $trx->detail)
        ->groupBy(fn ($line) => $line->varian?->menu_id)
        ->filter(fn ($group, $menuId) => $menuId !== null);

    if ($grouped->isEmpty()) {
        return [];
    }

    $names = MenuProduk::query()
        ->whereIn('menu_id', $grouped->keys())
        ->pluck('nama_menu', 'menu_id');

    return $grouped
        ->map(function ($group, $menuId) use ($portionCosts, $names) {
            $qty = (int) $group->sum('qty');
            $omzet = (float) $group->sum('subtotal');

            $hpp = $group->sum(function ($line) use ($portionCosts) {
                if (!array_key_exists($line->varian_id, $portionCosts)) {
                    return 0.0;
                }

                return (int) $line->qty
                    * $portionCosts[$line->varian_id];
            });

            $hppMissingQty = (int) $group
                ->filter(
                    fn ($line) => !array_key_exists(
                        $line->varian_id,
                        $portionCosts
                    )
                )
                ->sum('qty');

            return [
                'menu_id' => (int) $menuId,
                'name' => $names[$menuId] ?? '-',
                'qty' => $qty,
                'omzet' => $omzet,
                'hpp' => (float) $hpp,
                'hpp_missing_qty' => $hppMissingQty,
                'laba' => $omzet - (float) $hpp,
            ];
        })
        ->sortByDesc('qty')
        ->values()
        ->all();
}

    /**
     * Mutasi stok per bahan (satuan dasar): masuk / keluar / waste.
     *
     * @return array<int, array{bahan_id: int, name: string, satuan: string, masuk: float, keluar: float, waste: float, stok_saat_ini: float}>
     */
    public function stockMutations(
        ?int $cabangId,
        ?string $from = null,
        ?string $to = null
    ): array {
        $aggregated = StockMovement::query()
            ->when(
                $cabangId !== null,
                fn ($query) => $query->where('cabang_id', $cabangId),
                fn ($query) => $query->whereNotNull('cabang_id')
            )
            ->when(
                $from !== null,
                fn ($query) => $query->whereDate('tanggal', '>=', $from)
            )
            ->when(
                $to !== null,
                fn ($query) => $query->whereDate('tanggal', '<=', $to)
            )
            ->selectRaw("
                bahan_id,
                SUM(CASE WHEN jenis_mutasi = 'penerimaan_cabang' THEN jumlah ELSE 0 END) AS masuk,
                SUM(CASE WHEN jenis_mutasi = 'penjualan' THEN jumlah ELSE 0 END) AS keluar,
                SUM(CASE WHEN jenis_mutasi = 'waste' THEN jumlah ELSE 0 END) AS waste
            ")
            ->groupBy('bahan_id')
            ->get()
            ->keyBy('bahan_id');

        if ($aggregated->isEmpty()) {
            return [];
        }

        $ingredients = BahanBaku::query()
            ->whereIn('bahan_id', $aggregated->keys())
            ->get([
                'bahan_id',
                'nama_bahan',
                'satuan',
                'nama_kemasan',
                'isi_per_kemasan',
            ])
            ->keyBy('bahan_id');

        $currentStocks = StokCabang::query()
            ->when(
                $cabangId !== null,
                fn ($query) => $query->where('cabang_id', $cabangId)
            )
            ->whereIn('bahan_id', $aggregated->keys())
            ->selectRaw('bahan_id, SUM(jumlah_stok) AS total_stok')
            ->groupBy('bahan_id')
            ->pluck('total_stok', 'bahan_id');

        return $aggregated
            ->map(function ($row, $bahanId) use ($ingredients, $currentStocks) {
                $bahan = $ingredients->get($bahanId);

                return [
                    'bahan_id' => (int) $bahanId,
                    'name' => $bahan?->nama_bahan ?? '-',
                    'satuan' => $bahan?->satuan ?? '',
                    'nama_kemasan' => $bahan?->nama_kemasan ?? '',
                    'isi_per_kemasan' => (float) ($bahan?->isi_per_kemasan ?? 1),
                    'masuk' => (float) ($row->masuk ?? 0),
                    'keluar' => (float) ($row->keluar ?? 0),
                    'waste' => (float) ($row->waste ?? 0),
                    'stok_saat_ini' => (float) ($currentStocks[$bahanId] ?? 0),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }
    /**
     * Perbandingan kinerja finansial seluruh cabang (omzet, HPP, waste, laba, margin).
     *
     * @return array<int, array{cabang_id: int, nama_cabang: string, count: int, omzet: float, hpp: float, waste: float, waste_count: int, laba: float, margin: float}>
     */
    public function branchComparison(?string $from = null, ?string $to = null): array
    {
        $branches = Cabang::query()
            ->orderBy('nama_cabang')
            ->get(['cabang_id', 'nama_cabang']);

        if ($branches->isEmpty()) {
            return [];
        }

        $portionCosts = $this->portionCosts();
        $unitCosts = $this->unitCosts();
        $trxStats = [];

        TransaksiPenjualan::query()
            ->select(['transaksi_id', 'cabang_id', 'tanggal'])
            ->where('status', 'berhasil')
            ->when($from !== null, fn ($query) => $query->whereDate('tanggal', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('tanggal', '<=', $to))
            ->with(['detail'])
            ->get()
            ->each(function (TransaksiPenjualan $trx) use (&$trxStats, $portionCosts): void {
                $cabangId = (int) $trx->cabang_id;
                $row = $trxStats[$cabangId] ?? ['count' => 0, 'omzet' => 0.0, 'hpp' => 0.0];
                $row['count'] += 1;

                foreach ($trx->detail as $line) {
                    $row['omzet'] += (float) $line->subtotal;
                    $row['hpp'] += (int) $line->qty * ($portionCosts[$line->varian_id] ?? 0.0);
                }

                $trxStats[$cabangId] = $row;
            });

        $wasteStats = [];

        WasteLog::query()
            ->when($from !== null, fn ($query) => $query->whereDate('tanggal', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('tanggal', '<=', $to))
            ->get(['cabang_id', 'bahan_id', 'qty'])
            ->each(function (WasteLog $waste) use (&$wasteStats, $unitCosts): void {
                $cabangId = (int) $waste->cabang_id;
                $row = $wasteStats[$cabangId] ?? ['waste' => 0.0, 'waste_count' => 0];
                $row['waste'] += (float) $waste->qty * ($unitCosts[$waste->bahan_id] ?? 0.0);
                $row['waste_count'] += 1;
                $wasteStats[$cabangId] = $row;
            });

        return $branches
            ->map(function (Cabang $cabang) use ($trxStats, $wasteStats): array {
                $t = $trxStats[$cabang->cabang_id] ?? ['count' => 0, 'omzet' => 0.0, 'hpp' => 0.0];
                $w = $wasteStats[$cabang->cabang_id] ?? ['waste' => 0.0, 'waste_count' => 0];
                $laba = $t['omzet'] - $t['hpp'] - $w['waste'];

                return [
                    'cabang_id' => (int) $cabang->cabang_id,
                    'nama_cabang' => $cabang->nama_cabang,
                    'count' => $t['count'],
                    'omzet' => $t['omzet'],
                    'hpp' => $t['hpp'],
                    'waste' => $w['waste'],
                    'waste_count' => $w['waste_count'],
                    'laba' => $laba,
                    'margin' => $t['omzet'] > 0 ? ($laba / $t['omzet']) * 100 : 0.0,
                ];
            })
            ->sort(fn (array $a, array $b): int => [$b['omzet'], $a['nama_cabang']] <=> [$a['omzet'], $b['nama_cabang']])
            ->values()
            ->all();
    }

    /**
     * Ringkasan dashboard manager untuk 1 cabang:
     * omzet/hpp/waste hari ini, delta vs kemarin, stok menipis, pesanan DC.
     *
     * @return array<string, mixed>
     */
    public function branchSummary(int $cabangId): array
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        $daily = collect($this->dailyProfit($cabangId, $yesterday, $today))->keyBy('date');

        $todayRow = $daily->get($today);
        $yesterdayRow = $daily->get($yesterday);

        $omzet = $todayRow['omzet'] ?? 0.0;
        $hpp = $todayRow['hpp'] ?? 0.0;
        $waste = $todayRow['waste'] ?? 0.0;
        $prevOmzet = $yesterdayRow['omzet'] ?? 0.0;

        $lowStats = StokCabang::query()
            ->where('cabang_id', $cabangId)
            ->whereColumn('jumlah_stok', '<', 'stok_minimum')
            ->selectRaw('COUNT(*) AS low_count, SUM(CASE WHEN jumlah_stok <= 0 THEN 1 ELSE 0 END) AS low_habis')
            ->first();

        $shipmentStats = SuratJalan::query()
            ->where('cabang_id', $cabangId)
            ->whereIn('status', ['disiapkan', 'dikirim'])
            ->selectRaw("COUNT(*) AS dc_pending, SUM(CASE WHEN status = 'dikirim' THEN 1 ELSE 0 END) AS dc_sent")
            ->first();

        return [
            'date' => $today,
            'omzet' => $omzet,
            'hpp' => $hpp,
            'waste' => $waste,
            'waste_count' => $todayRow['waste_count'] ?? 0,
            'laba' => $omzet - $hpp - $waste,
            'delta_pct' => $prevOmzet > 0 ? ($omzet - $prevOmzet) / $prevOmzet * 100 : null,
            'low_count' => (int) ($lowStats?->low_count ?? 0),
            'low_habis' => (int) ($lowStats?->low_habis ?? 0),
            'dc_pending' => (int) ($shipmentStats?->dc_pending ?? 0),
            'dc_sent' => (int) ($shipmentStats?->dc_sent ?? 0),
        ];
    }
}
