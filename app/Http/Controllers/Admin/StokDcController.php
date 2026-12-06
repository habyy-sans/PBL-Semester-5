<?php

namespace App\Http\Controllers\Admin;

use App\Models\Dc;
use App\Models\StokDc;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StokDcController extends BaseStokController
{
    protected function modelClass(): string
    {
        return StokDc::class;
    }

    protected function locationRelation(): string
    {
        return 'dc';
    }

    protected function locationFilterKey(): string
    {
        return 'dc_id';
    }

    protected function viewTitle(): string
    {
        return 'Stok Gudang DC';
    }

    protected function viewDescription(): string
    {
        return 'Pantau persediaan gudang Distribution Center dan atur batas minimum stok pusat.';
    }

    protected function typeKey(): string
    {
        return 'dc';
    }

    protected function indexRouteName(): string
    {
        return 'admin.stok-dc.index';
    }

    protected function locationOptions(): EloquentCollection
    {
        return Dc::query()->orderBy('nama_dc')->get(['dc_id', 'nama_dc']);
    }

    protected function minimumSuccessMessage(): string
    {
        return 'Batas minimum stok gudang DC berhasil diperbarui.';
    }

    public function updateMinimum(Request $request, StokDc $stokDc): RedirectResponse
    {
        return $this->persistMinimumUpdate($request, $stokDc);
    }
}
