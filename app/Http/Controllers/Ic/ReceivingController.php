<?php

namespace App\Http\Controllers\Ic;

use App\Http\Controllers\Controller;
use App\Models\BahanBaku;
use App\Models\DetailDraftInstruksi;
use App\Models\DetailSuratJalan;
use App\Models\DraftInstruksi;
use App\Models\KonfirmasiPenerimaan;
use App\Models\StockMovement;
use App\Models\StokCabang;
use App\Models\SuratJalan;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReceivingController extends Controller
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $items = BahanBaku::query()
            ->with(['stokCabang' => fn ($q) => $q->where('cabang_id', $user->cabang_id)])
            ->orderBy('bahan_id')->get()
            ->mapWithKeys(function ($b) {
                $stok = $b->stokCabang->first();

                return [(string) $b->bahan_id => [
                    'stock' => (float) ($stok->jumlah_stok ?? 0),
                    'name' => $b->nama_bahan,
                    'category' => $b->kategori,
                    'pack' => $b->nama_kemasan,
                    'size' => (float) $b->isi_per_kemasan,
                    'unit' => $b->satuan,
                    'price' => (float) $b->harga_beli,
                ]];
            })->all();

        $shipments = SuratJalan::query()
            ->where('cabang_id', $user->cabang_id)
            ->with(['detail.bahan', 'konfirmasi'])
            ->orderByDesc('surat_jalan_id')
            ->get()
            ->map(fn ($sj) => $this->format($sj))
            ->values()->all();

        return view('ic.PenerimaanBarang.index', [
            'items' => $items,
            'shipments' => $shipments,
        ]);
    }

    public function confirm(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.bahan_id' => ['required', 'integer', 'exists:bahan_baku,bahan_id'],
            'items.*.qty_diterima' => ['required', 'numeric', 'min:0'],
            'items.*.catatan' => ['nullable', 'string', 'max:255'],
            'kondisi' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $request->user();

        return DB::transaction(function () use ($data, $user, $id) {
            $sj = SuratJalan::query()
                ->where('surat_jalan_id', $id)
                ->where('cabang_id', $user->cabang_id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($sj->status !== 'dikirim', 422, 'Hanya surat jalan berstatus dikirim yang bisa dikonfirmasi.');

            abort_if($sj->konfirmasi()->exists(), 422, 'Surat jalan sudah dikonfirmasi.');

            $detailMap = DetailSuratJalan::query()
                ->where('surat_jalan_id', $sj->surat_jalan_id)
                ->lockForUpdate()
                ->get()
                ->keyBy('bahan_id');

            $bahanIds = array_map(fn (array $item) => (int) $item['bahan_id'], $data['items']);

            abort_if(
                count($bahanIds) !== count(array_unique($bahanIds)),
                422,
                'Terdapat detail ganda: setiap bahan hanya boleh dikonfirmasi tepat satu kali.'
            );

            abort_if(
                array_diff($bahanIds, $detailMap->keys()->all()) !== []
                || array_diff($detailMap->keys()->all(), $bahanIds) !== [],
                422,
                'Konfirmasi penerimaan harus mencakup semua detail surat jalan.'
            );

            $stokMap = StokCabang::query()
                ->where('cabang_id', $sj->cabang_id)
                ->whereIn('bahan_id', $bahanIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('bahan_id');

            $bahanMap = BahanBaku::query()->whereIn('bahan_id', $bahanIds)->get()->keyBy('bahan_id');

            $notes = [];
            $hasDiff = false;

            foreach ($data['items'] as $item) {
                $detail = $detailMap->get($item['bahan_id']);
                abort_if($detail === null, 422, 'Bahan tidak ada di surat jalan.');

                $qtyDiterima = (float) $item['qty_diterima'];

                abort_if(
                    $qtyDiterima > (float) $detail->qty_dikirim + 0.0001,
                    422,
                    'Jumlah diterima melebihi jumlah dikirim.'
                );

                if (abs($qtyDiterima - (float) $detail->qty_dikirim) > 0.0001) {
                    $hasDiff = true;
                }

                $detail->qty_diterima = $qtyDiterima;
                $detail->save();

                $bahan = $bahanMap->get($item['bahan_id']);
                $qtyBase = $qtyDiterima;

                if ($qtyBase > 0) {
                    $stok = $stokMap->get($item['bahan_id']);

                    if ($stok === null) {
                        $stok = StokCabang::query()->create([
                            'cabang_id' => $sj->cabang_id,
                            'bahan_id' => $item['bahan_id'],
                            'jumlah_stok' => 0,
                            'stok_minimum' => 0,
                        ]);
                        $stokMap->put($item['bahan_id'], $stok);
                    }

                    $stok->jumlah_stok = (float) $stok->jumlah_stok + $qtyBase;
                    $stok->save();

                    StockMovement::query()->create([
                        'bahan_id' => $item['bahan_id'],
                        'cabang_id' => $sj->cabang_id,
                        'dc_id' => null,
                        'jenis_mutasi' => 'penerimaan_cabang',
                        'jumlah' => $qtyBase,
                        'referensi_id' => $sj->surat_jalan_id,
                        'tanggal' => now(),
                        'keterangan' => 'Penerimaan '.sprintf('#SJ-%03d', $sj->surat_jalan_id),
                        'kelompok_id' => null,
                    ]);
                }

                if (! empty($item['catatan'])) {
                    $cleanCatatan = str_replace([';', ':'], [',', '-'], trim($item['catatan']));
                    $notes[] = $bahan?->nama_bahan.': '.$cleanCatatan;
                }
            }

            KonfirmasiPenerimaan::query()->create([
                'surat_jalan_id' => $sj->surat_jalan_id,
                'kepala_shift_id' => $user->user_id,
                'tanggal_konfirmasi' => now(),
                'kondisi' => $data['kondisi'] ?? (($hasDiff ? 'selisih' : 'baik').($notes === [] ? '' : ': '.implode('; ', $notes))),
            ]);

            $sj->status = 'selesai';
            $sj->save();

            // Draft restock yang seluruh kuantitasnya sudah terkirim dan semua surat jalannya selesai ditandai selesai,
            // supaya status di halaman Manager berubah menjadi "diterima".
            $this->completeDrafts($detailMap->pluck('detail_draft_id')->filter()->all());
            // Beri tahu DC bahwa surat jalannya sudah diterima cabang.
            $this->notifications->shipmentReceived($sj, $hasDiff);

            return response()->json([
                'surat_jalan_id' => $sj->surat_jalan_id,
                'no' => sprintf('#SJ-%03d', $sj->surat_jalan_id),
                'status' => 'diterima',
            ]);
        });
    }

    /**
     * @param  array<int, int>  $detailDraftIds
     */
    private function completeDrafts(array $detailDraftIds): void
    {
        if ($detailDraftIds === []) {
            return;
        }

        $draftIds = DetailDraftInstruksi::query()
            ->whereIn('detail_draft_id', $detailDraftIds)
            ->pluck('draft_id')
            ->unique();

        foreach ($draftIds as $draftId) {
            $draftDetails = DetailDraftInstruksi::query()
                ->where('draft_id', $draftId)
                ->get(['detail_draft_id', 'qty_diminta']);

            if ($draftDetails->isEmpty()) {
                continue;
            }

            $allDetailDraftIds = $draftDetails->pluck('detail_draft_id')->all();

            $stillOpen = SuratJalan::query()
                ->whereIn('status', ['disiapkan', 'dikirim'])
                ->whereHas('detail', fn ($q) => $q->whereIn('detail_draft_id', $allDetailDraftIds))
                ->exists();

            if ($stillOpen) {
                continue;
            }

            $sentByDetail = DetailSuratJalan::query()
                ->whereIn('detail_draft_id', $allDetailDraftIds)
                ->whereHas('suratJalan', fn ($q) => $q->where('status', '!=', 'dibatalkan'))
                ->selectRaw('detail_draft_id, SUM(qty_dikirim) AS total_dikirim')
                ->groupBy('detail_draft_id')
                ->pluck('total_dikirim', 'detail_draft_id');

            $allFulfilled = $draftDetails->every(
                fn ($detail): bool => (float) ($sentByDetail[$detail->detail_draft_id] ?? 0) >= (float) $detail->qty_diminta - 0.0001
            );

            if ($allFulfilled) {
                DraftInstruksi::query()
                    ->where('draft_id', $draftId)
                    ->where('status', 'diproses')
                    ->update(['status' => 'selesai']);
            }
        }
    }

    private function format(SuratJalan $sj): array
    {
        $notes = KonfirmasiPenerimaan::parseItemNotes($sj->konfirmasi?->kondisi);

        $items = $sj->detail->map(fn ($d) => [
            'item' => (string) $d->bahan_id,
            'sent' => (float) $d->qty_dikirim,
            'received' => $d->qty_diterima === null ? null : (float) $d->qty_diterima,
            // Harus string (bukan null): view memanggil line.note.trim().
            'note' => $notes[$d->bahan?->nama_bahan ?? ''] ?? '',
        ])->values()->all();

        return [
            'id' => $sj->surat_jalan_id,
            'no' => sprintf('#SJ-%03d', $sj->surat_jalan_id),
            'date' => $sj->tanggal_kirim?->format('d M Y') ?? '-',
            'origin' => 'DC',
            'status' => $sj->computed_status,
            'items' => $items,
        ];
    }
}
