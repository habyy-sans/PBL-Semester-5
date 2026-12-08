<?php

namespace Tests\Feature;

use App\Models\BahanBaku;
use App\Models\Dc;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UiBugfixTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_menu_create_renders_without_recipe_repeater_when_no_bahan_exists(): void
    {
        $admin = Pengguna::query()->create([
            'nama_lengkap' => 'Admin UI',
            'username' => 'admin.ui',
            'email' => 'admin.ui@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.admin.db'),
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.menu-produk.create'));

        $response->assertOk();
        $response->assertDontSee('createRecipeState(', false);
    }

    public function test_dc_shipment_view_renders_valid_printer_svg_icon(): void
    {
        $dc = Dc::query()->create([
            'nama_dc' => 'DC Printer',
            'alamat' => 'Jl. Cetak',
        ]);
        $dcUser = Pengguna::query()->create([
            'nama_lengkap' => 'DC UI',
            'username' => 'dc.ui',
            'email' => 'dc.ui@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.dc.db'),
            'dc_id' => $dc->dc_id,
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($dcUser)->get(route('dc.shipment'));

        $response->assertOk();
        $response->assertSee('<turbo-frame id="role-page"', false);
        $response->assertSee('data-turbo-action="replace"', false);
        $response->assertSee('data-turbo-frame="role-page"', false);
        $response->assertDontSee('<icon name="printer"', false);
        $response->assertSee('<svg', false);
    }

    public function test_dc_stok_dc_actions_redirect_directly_to_stok_dc_with_flash(): void
    {
        $dc = Dc::query()->create([
            'nama_dc' => 'DC Redirect',
            'alamat' => 'Jl. Flash',
        ]);
        $dcUser = Pengguna::query()->create([
            'nama_lengkap' => 'DC Redirect',
            'username' => 'dc.redirect',
            'email' => 'dc.redirect@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.dc.db'),
            'dc_id' => $dc->dc_id,
            'status' => 'aktif',
        ]);

        $storeResponse = $this->actingAs($dcUser)->post(route('dc.bahan-baku.store'), [
            'nama_bahan' => 'Sirup Hazelnut',
            'kategori' => 'Sirup',
            'satuan' => 'ml',
            'nama_kemasan' => 'Botol',
            'isi_per_kemasan' => 750,
            'harga_beli' => 85000,
            'stok_awal' => 1500,
            'stok_minimum' => 200,
        ]);

        $storeResponse->assertRedirect(route('dc.stok-dc.index'));
        $storeResponse->assertSessionHas('success');

        $bahanId = BahanBaku::query()
            ->where('nama_bahan', 'Sirup Hazelnut')
            ->value('bahan_id');

        $updateResponse = $this->actingAs($dcUser)->put(route('dc.bahan-baku.update', $bahanId), [
            'nama_bahan' => 'Sirup Hazelnut Premium',
            'kategori' => 'Sirup',
            'satuan' => 'ml',
            'nama_kemasan' => 'Botol',
            'isi_per_kemasan' => 750,
            'harga_beli' => 90000,
        ]);

        $updateResponse->assertRedirect(route('dc.stok-dc.index'));
        $updateResponse->assertSessionHas('success');

        $addStockResponse = $this->actingAs($dcUser)->post(route('dc.stok-dc.add-stock', $bahanId), [
            'jumlah' => 750,
        ]);

        $addStockResponse->assertRedirect(route('dc.stok-dc.index'));
        $addStockResponse->assertSessionHas('success');
    }
}
