<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\Dc;
use App\Models\MenuProduk;
use App\Models\ResepMenu;
use App\Models\StokCabang;
use App\Models\StokDc;
use App\Models\VarianMenu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminMasterSyncService
{
    /**
     * Inisialisasi baris stok awal (0/0) untuk cabang baru pada seluruh bahan baku.
     */
    public function initializeStockForBranch(Cabang $cabang): int
    {
        $bahanIds = BahanBaku::query()->pluck('bahan_id');

        if ($bahanIds->isEmpty()) {
            return 0;
        }

        return DB::table('stok_cabang')->insertOrIgnore(
            $this->buildZeroStockRows('cabang_id', (int) $cabang->cabang_id, 'bahan_id', $bahanIds->all())
        );
    }

    /**
     * Inisialisasi baris stok awal (0/0) untuk DC baru pada seluruh bahan baku.
     */
    public function initializeStockForDc(Dc $dc): int
    {
        $bahanIds = BahanBaku::query()->pluck('bahan_id');

        if ($bahanIds->isEmpty()) {
            return 0;
        }

        return DB::table('stok_dc')->insertOrIgnore(
            $this->buildZeroStockRows('dc_id', (int) $dc->dc_id, 'bahan_id', $bahanIds->all())
        );
    }

    /**
     * Inisialisasi baris stok awal (0/0) untuk bahan baku baru di seluruh cabang dan DC.
     *
     * @return array{cabang: int, dc: int}
     */
    public function initializeStockForIngredient(BahanBaku $bahan): array
    {
        $cabangIds = Cabang::query()->pluck('cabang_id');
        $dcIds = Dc::query()->pluck('dc_id');

        $cabangInserted = $cabangIds->isNotEmpty()
            ? DB::table('stok_cabang')->insertOrIgnore(
                $this->buildZeroStockRows('bahan_id', (int) $bahan->bahan_id, 'cabang_id', $cabangIds->all())
            )
            : 0;

        $dcInserted = $dcIds->isNotEmpty()
            ? DB::table('stok_dc')->insertOrIgnore(
                $this->buildZeroStockRows('bahan_id', (int) $bahan->bahan_id, 'dc_id', $dcIds->all())
            )
            : 0;

        return [
            'cabang' => $cabangInserted,
            'dc' => $dcInserted,
        ];
    }

    /**
     * Buat varian default "Regular" (harga tambahan 0) agar menu langsung siap dipasangi resep.
     */
    public function createDefaultVariantForMenu(MenuProduk $menu): VarianMenu
    {
        return VarianMenu::query()->firstOrCreate(
            [
                'menu_id' => $menu->menu_id,
                'nama_varian' => 'Regular',
            ],
            [
                'harga_tambahan' => 0,
            ]
        );
    }

    public function hasActiveStockForBranch(Cabang $cabang): bool
    {
        return $this->applyActiveStockFilter(
            StokCabang::query()->where('cabang_id', $cabang->cabang_id)
        )->exists();
    }

    public function hasActiveStockForDc(Dc $dc): bool
    {
        return $this->applyActiveStockFilter(
            StokDc::query()->where('dc_id', $dc->dc_id)
        )->exists();
    }

    public function hasActiveStockForIngredient(BahanBaku $bahan): bool
    {
        return $this->applyActiveStockFilter(
            StokCabang::query()->where('bahan_id', $bahan->bahan_id)
        )->exists()
            || $this->applyActiveStockFilter(
                StokDc::query()->where('bahan_id', $bahan->bahan_id)
            )->exists();
    }

    public function pruneZeroStockForBranch(Cabang $cabang): void
    {
        $this->pruneZeroStock(StokCabang::query()->where('cabang_id', $cabang->cabang_id));
    }

    public function pruneZeroStockForDc(Dc $dc): void
    {
        $this->pruneZeroStock(StokDc::query()->where('dc_id', $dc->dc_id));
    }

    public function pruneZeroStockForIngredient(BahanBaku $bahan): void
    {
        $this->pruneZeroStock(StokCabang::query()->where('bahan_id', $bahan->bahan_id));
        $this->pruneZeroStock(StokDc::query()->where('bahan_id', $bahan->bahan_id));
    }

    /**
     * @param  array<int, int|string>  $targetIds
     * @return array<int, array<string, int>>
     */
    private function buildZeroStockRows(string $fixedCol, int $fixedId, string $iterCol, array $targetIds): array
    {
        return array_map(static fn (int|string $targetId): array => [
            $fixedCol => $fixedId,
            $iterCol => (int) $targetId,
            'jumlah_stok' => 0,
            'stok_minimum' => 0,
        ], $targetIds);
    }

    private function applyActiveStockFilter(Builder $query): Builder
    {
        return $query->where(function (Builder $sub): void {
            $sub->where('jumlah_stok', '>', 0)
                ->orWhere('stok_minimum', '>', 0);
        });
    }

    private function pruneZeroStock(Builder $query): void
    {
        $query->where('jumlah_stok', '<=', 0)
            ->where('stok_minimum', '<=', 0)
            ->delete();
    }

    /**
     * Sinkronkan seluruh komposisi bahan baku untuk satu varian menu secara atomik.
     *
     * @param  array<int, array{bahan_id: int|string, jumlah_bahan: float|int|string}>  $items
     */
    public function syncRecipeForVariant(VarianMenu $varian, array $items): int
    {
        $normalized = [];

        foreach ($items as $item) {
            $bahanId = (int) $item['bahan_id'];
            $normalized[$bahanId] = (float) $item['jumlah_bahan'];
        }

        return DB::transaction(function () use ($varian, $normalized): int {
            $existingIds = ResepMenu::query()
                ->where('varian_id', $varian->varian_id)
                ->lockForUpdate()
                ->pluck('bahan_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $toDelete = array_diff($existingIds, array_keys($normalized));

            if ($toDelete !== []) {
                ResepMenu::query()
                    ->where('varian_id', $varian->varian_id)
                    ->whereIn('bahan_id', $toDelete)
                    ->delete();
            }

            $upsertRows = [];

            foreach ($normalized as $bahanId => $qty) {
                $upsertRows[] = [
                    'varian_id' => $varian->varian_id,
                    'bahan_id' => $bahanId,
                    'jumlah_bahan' => $qty,
                ];
            }

            if ($upsertRows !== []) {
                ResepMenu::query()->upsert($upsertRows, ['varian_id', 'bahan_id'], ['jumlah_bahan']);
            }

            return count($normalized);
        });
    }

    public function clearRecipeForVariant(VarianMenu $varian): int
    {
        return DB::transaction(function () use ($varian): int {
            return ResepMenu::query()
                ->where('varian_id', $varian->varian_id)
                ->delete();
        });
    }

    public function calculateVariantHpp(VarianMenu $varian): float
    {
        $total = 0.0;

        foreach ($varian->resep as $resep) {
            $bahan = $resep->bahan;
            if ($bahan === null) {
                continue;
            }

            $isi = (float) $bahan->isi_per_kemasan;
            $unitCost = (float) $bahan->harga_beli / ($isi > 0 ? $isi : 1.0);
            $total += (float) $resep->jumlah_bahan * $unitCost;
        }

        return $total;
    }

    /**
     * Katalog bahan baku terurut beserta biaya per satuan dasar untuk komponen Recipe Builder.
     *
     * @return array<int, array{bahan_id: int, nama_bahan: string, kategori: string, satuan: string, unit_cost: float}>
     */
    public function ingredientCatalogPayload(): array
    {
        return BahanBaku::query()
            ->orderBy('nama_bahan')
            ->get(['bahan_id', 'nama_bahan', 'kategori', 'satuan', 'harga_beli', 'isi_per_kemasan'])
            ->map(function (BahanBaku $bahan): array {
                $isi = (float) $bahan->isi_per_kemasan;

                return [
                    'bahan_id' => (int) $bahan->bahan_id,
                    'nama_bahan' => $bahan->nama_bahan,
                    'kategori' => $bahan->kategori ?? '',
                    'satuan' => $bahan->satuan,
                    'unit_cost' => (float) $bahan->harga_beli / ($isi > 0 ? $isi : 1.0),
                ];
            })
            ->values()
            ->all();
    }
}
