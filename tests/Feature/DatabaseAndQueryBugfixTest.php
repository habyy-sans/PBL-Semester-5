<?php

namespace Tests\Feature;

use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\Dc;
use App\Models\DetailDraftInstruksi;
use App\Models\DraftInstruksi;
use App\Models\Pengguna;
use App\Models\StockMovement;
use App\Models\StokDc;
use App\Models\SuratJalan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseAndQueryBugfixTest extends TestCase
{
    use RefreshDatabase;

    public function test_surat_jalan_catatan_and_performance_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasColumn('surat_jalan', 'catatan'));
        $this->assertTrue(Schema::hasIndex('notifications', 'notifications_user_read_index'));
        $this->assertTrue(Schema::hasIndex('transaksi_penjualan', 'transaksi_cabang_status_tanggal_index'));
        $this->assertTrue(Schema::hasIndex('stock_movements', 'stock_movements_cabang_tanggal_index'));
        $this->assertTrue(Schema::hasIndex('surat_jalan', 'surat_jalan_dc_status_index'));
        $this->assertTrue(Schema::hasIndex('stok_dc', 'stok_dc_dc_qty_index'));
    }

    public function test_dc_shipment_store_persists_catatan_on_partial_shipment(): void
    {
        $cabang = Cabang::query()->create([
            'nama_cabang' => 'Cabang Catatan',
            'alamat' => 'Jl. Mawar',
        ]);
        $dc = Dc::query()->create([
            'nama_dc' => 'DC Catatan',
            'alamat' => 'Jl. Logistik',
        ]);
        $dcUser = Pengguna::query()->create([
            'nama_lengkap' => 'Admin DC',
            'username' => 'dc.note.user',
            'email' => 'dc.note@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.dc.db'),
            'dc_id' => $dc->dc_id,
            'status' => 'aktif',
        ]);
        $manager = Pengguna::query()->create([
            'nama_lengkap' => 'Manager Catatan',
            'username' => 'mgr.note.user',
            'email' => 'mgr.note@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.manager.db'),
            'cabang_id' => $cabang->cabang_id,
            'status' => 'aktif',
        ]);
        $bahan = BahanBaku::query()->create([
            'nama_bahan' => 'Gula Cair',
            'kategori' => 'Pemanis',
            'satuan' => 'ml',
            'nama_kemasan' => 'Jerigen',
            'isi_per_kemasan' => 1000,
            'harga_beli' => 25000,
            'minimum_order_qty' => 1,
        ]);
        StokDc::query()->create([
            'dc_id' => $dc->dc_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 5000,
            'stok_minimum' => 500,
        ]);
        $draft = DraftInstruksi::query()->create([
            'cabang_id' => $cabang->cabang_id,
            'dibuat_oleh' => $manager->user_id,
            'asal' => 'manual',
            'status' => 'disetujui',
            'dibuat_pada' => now(),
        ]);
        $detail = DetailDraftInstruksi::query()->create([
            'draft_id' => $draft->draft_id,
            'bahan_id' => $bahan->bahan_id,
            'qty_diminta' => 2000,
        ]);

        $response = $this->actingAs($dcUser)->postJson(route('dc.shipment.store'), [
            'draft_id' => $draft->draft_id,
            'catatan' => 'Kirim parsial tahap pertama',
            'items' => [
                [
                    'detail_draft_id' => $detail->detail_draft_id,
                    'bahan_id' => $bahan->bahan_id,
                    'qty_dikirim' => 1000,
                ],
            ],
        ]);

        $response->assertStatus(201);
        $sjId = (int) $response->json('surat_jalan_id');
        $this->assertSame('Kirim parsial tahap pertama', SuratJalan::query()->findOrFail($sjId)->catatan);
    }

    public function test_dc_mutation_keyword_filter_is_portable_and_escapes_wildcards(): void
    {
        $dc = Dc::query()->create([
            'nama_dc' => 'DC Cari',
            'alamat' => 'Jl. Logistik',
        ]);
        $dcUser = Pengguna::query()->create([
            'nama_lengkap' => 'Petugas DC',
            'username' => 'dc.search',
            'email' => 'dc.search@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.dc.db'),
            'dc_id' => $dc->dc_id,
            'status' => 'aktif',
        ]);
        $match = BahanBaku::query()->create([
            'nama_bahan' => 'Matcha 100% Organik',
            'kategori' => 'Bubuk',
            'satuan' => 'gram',
            'nama_kemasan' => 'Pouch',
            'isi_per_kemasan' => 500,
            'harga_beli' => 90000,
            'minimum_order_qty' => 1,
        ]);
        $other = BahanBaku::query()->create([
            'nama_bahan' => 'Kopi Espresso 1000',
            'kategori' => 'Kopi',
            'satuan' => 'gram',
            'nama_kemasan' => 'Pack',
            'isi_per_kemasan' => 1000,
            'harga_beli' => 120000,
            'minimum_order_qty' => 1,
        ]);

        StockMovement::query()->create([
            'bahan_id' => $match->bahan_id,
            'dc_id' => $dc->dc_id,
            'jenis_mutasi' => 'penerimaan_dc',
            'jumlah' => 500,
            'tanggal' => now(),
        ]);
        StockMovement::query()->create([
            'bahan_id' => $other->bahan_id,
            'dc_id' => $dc->dc_id,
            'jenis_mutasi' => 'penerimaan_dc',
            'jumlah' => 1000,
            'tanggal' => now(),
        ]);

        $this->actingAs($dcUser)
            ->post(route('dc.mutation.filter'), ['keyword' => '100%'])
            ->assertRedirect(route('dc.mutation'));

        $response = $this->actingAs($dcUser)->get(route('dc.mutation'));
        $response->assertOk();
        $response->assertSee('Matcha 100% Organik');
        $response->assertDontSee('Kopi Espresso 1000');
    }

    public function test_login_is_case_insensitive_for_email_and_username(): void
    {
        $cabang = Cabang::query()->create([
            'nama_cabang' => 'Cabang Login',
            'alamat' => 'Jl. Asia Afrika',
        ]);
        Pengguna::query()->create([
            'nama_lengkap' => 'Kasir Case',
            'username' => 'kasir.case',
            'email' => 'kasir.case@kopsync.test',
            'password_hash' => Hash::make('secretpass'),
            'role' => config('menu.roles.kasir.db'),
            'cabang_id' => $cabang->cabang_id,
            'status' => 'aktif',
        ]);

        $this->post(route('login.attempt'), [
            'identifier' => 'KASIR.CASE@KOPSYNC.TEST',
            'password' => 'secretpass',
        ])->assertRedirect(route('kasir.pos'));

        $this->post(route('logout'));

        $this->post(route('login.attempt'), [
            'identifier' => 'KaSiR.cAsE',
            'password' => 'secretpass',
        ])->assertRedirect(route('kasir.pos'));
    }
}
