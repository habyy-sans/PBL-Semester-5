<?php

namespace App\Services;

use App\Models\BahanBaku;
use App\Models\MenuProduk;

/**
 * Payload katalog (items & menus) yang dikirim ke JavaScript halaman Kasir.
 */
class CatalogService
{
    /**
     * Items (bahan) + stok cabang, keyed by bahan_id.
     * Dipakai POS dan Riwayat Transaksi.
     *
     * @return array<int, array<string, mixed>>
     */
    public function items(?int $cabangId): array
    {
        $items = [];

        $query = BahanBaku::query()->orderBy('bahan_id');

        if ($cabangId !== null) {
            $query->with(['stokCabang' => fn ($query) => $query->where('cabang_id', $cabangId)]);
        }

        $query->get()
            ->each(function (BahanBaku $bahan) use (&$items, $cabangId) {
                $stok = $cabangId !== null ? $bahan->stokCabang->first() : null;

                $items[$bahan->bahan_id] = [
                    'name' => $bahan->nama_bahan,
                    'category' => $bahan->kategori,
                    'pack' => $bahan->nama_kemasan,
                    'size' => ($isi = (float) ($bahan->isi_per_kemasan ?? 0)) > 0 ? $isi : 1.0,
                    'unit' => $bahan->satuan,
                    'min' => (float) ($stok->stok_minimum ?? 0),
                    'price' => (float) $bahan->harga_beli,
                    'stock' => (float) ($stok->jumlah_stok ?? 0),
                    'minimum_order_qty' => (int) ($bahan->minimum_order_qty ?? 1),
                ];
            });

        return $items;
    }

    /**
     * Menus + resep varian default, keyed by menu_id.
     *
     * @return array<int, array<string, mixed>>
     */
    public function menus(): array
    {
        $menus = [];

        MenuProduk::query()
            ->with([
                'kategori',
                'varian' => fn ($q) => $q->orderBy('varian_id')->with('resep'),
            ])
            ->orderBy('menu_id')
            ->get()
            ->each(function (MenuProduk $menu) use (&$menus) {
                $recipe = [];

                // Varian default ("Regular") memegang resep/SOP.
                $varian = $menu->varian->first();

                if ($varian !== null) {
                    foreach ($varian->resep as $resep) {
                        $recipe[$resep->bahan_id] = (float) $resep->jumlah_bahan;
                    }
                }

                $menus[$menu->menu_id] = [
                    'name' => $menu->nama_menu,
                    'variant' => $varian?->nama_varian ?? 'Regular',
                    'category' => $menu->kategori?->nama_kategori ?? 'Lainnya',
                    'emoji' => $menu->emoji,
                    'image' => $menu->gambar_url,
                    'price' => (float) $menu->harga_jual + (float) ($varian?->harga_tambahan ?? 0),
                    'recipe' => (object) $recipe,
                ];
            });

        return $menus;
    }
}
