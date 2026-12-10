<?php

namespace App\Http\Controllers\Admin;

use App\Models\Cabang;
use App\Models\StokCabang;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StokCabangController extends BaseStokController
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    protected function modelClass(): string
    {
        return StokCabang::class;
    }

    protected function locationRelation(): string
    {
        return 'cabang';
    }

    protected function locationFilterKey(): string
    {
        return 'cabang_id';
    }

    protected function viewTitle(): string
    {
        return 'Stok Cabang';
    }

    protected function viewDescription(): string
    {
        return 'Pantau ketersediaan bahan baku di seluruh cabang dan atur batas minimum pengingat restock.';
    }

    protected function typeKey(): string
    {
        return 'cabang';
    }

    protected function indexRouteName(): string
    {
        return 'admin.stok-cabang.index';
    }

    protected function locationOptions(): EloquentCollection
    {
        return Cabang::query()->orderBy('nama_cabang')->get(['cabang_id', 'nama_cabang']);
    }

    protected function minimumSuccessMessage(): string
    {
        return 'Batas minimum stok cabang berhasil diperbarui.';
    }

    public function updateMinimum(Request $request, StokCabang $stokCabang): RedirectResponse
    {
        return $this->persistMinimumUpdate(
            $request,
            $stokCabang,
            function (StokCabang $stock, bool $wasLow): void {
                // Minimum dinaikkan hingga stok berada di bawahnya: beri tahu Manajer dan IC cabang.
                $this->notifications->lowStock($stock, $wasLow, 'min:'.now()->format('YmdHisu'));
            },
        );
    }
}
