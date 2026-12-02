<?php

namespace App\Http\Controllers\Dc;

use App\Http\Controllers\Controller;
use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\StokCabang;
use Illuminate\View\View;

class InventoryController extends Controller
{
    /**
     * Monitoring stok seluruh cabang DC.
     * Setiap cabang memiliki tabel tersendiri.
     */
    public function index(): View
    {
        $cabangList = Cabang::query()
            ->orderBy('cabang_id')
            ->get();

        $allBahan = BahanBaku::query()
            ->orderBy('nama_bahan')
            ->get();

        $bahanById = $allBahan->keyBy('bahan_id');

        $stokMap = StokCabang::query()
            ->get()
            ->groupBy('cabang_id');

        $branches = $cabangList->map(function (Cabang $cabang) use ($stokMap, $bahanById) {
            $rows = $stokMap
                ->get($cabang->cabang_id, collect())
                ->filter(fn ($stok) => $bahanById->has($stok->bahan_id))
                ->sortBy(fn ($stok) => $bahanById->get($stok->bahan_id)->nama_bahan)
                ->map(function ($stok) use ($cabang, $bahanById) {
                    $bahan = $bahanById->get($stok->bahan_id);

                    return [
                        'key' => $cabang->cabang_id.'|'.$bahan->bahan_id,
                        'store' => (string) $cabang->cabang_id,
                        'storeName' => $cabang->nama_cabang,
                        'bahanId' => (string) $bahan->bahan_id,
                        'stock' => (float) $stok->jumlah_stok,
                        'name' => $bahan->nama_bahan,
                        'category' => $bahan->kategori,
                        'pack' => $bahan->nama_kemasan,
                        'size' => ($isi = (float) ($bahan->isi_per_kemasan ?? 0)) > 0 ? $isi : 1.0,
                        'unit' => $bahan->satuan,
                        'min' => (float) $stok->stok_minimum,
                    ];
                })
                ->values()
                ->all();

            return [
                'id' => (string) $cabang->cabang_id,
                'name' => $cabang->nama_cabang,
                'rows' => $rows,
            ];
        })->values()->all();

        $bahanList = $allBahan
            ->map(fn (BahanBaku $bahan) => [
                'id' => (string) $bahan->bahan_id,
                'name' => $bahan->nama_bahan,
            ])
            ->values()
            ->all();

        return view('dc.inventory.index', compact(
            'branches',
            'bahanList'
        ));
    }
}
