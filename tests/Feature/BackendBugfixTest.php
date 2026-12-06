<?php

namespace Tests\Feature;

use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\Dc;
use App\Models\KategoriMenu;
use App\Models\MenuProduk;
use App\Models\Pengguna;
use App\Models\ResepMenu;
use App\Models\StockMovement;
use App\Models\TransaksiPenjualan;
use App\Models\VarianMenu;
use App\Services\AdminMasterSyncService;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BackendBugfixTest extends TestCase
{
    use RefreshDatabase;

    private function makeBranch(string $name = 'Cabang Backend'): Cabang
    {
        return Cabang::query()->create([
            'nama_cabang' => $name,
            'alamat' => 'Jl. Teknik',
        ]);
    }

    private function makeUser(string $roleKey, ?int $cabangId = null, string $status = 'aktif'): Pengguna
    {
        return Pengguna::query()->create([
            'nama_lengkap' => 'User '.uniqid(),
            'username' => 'usr.'.uniqid(),
            'email' => 'usr.'.uniqid().'@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config("menu.roles.{$roleKey}.db"),
            'cabang_id' => $cabangId,
            'status' => $status,
        ]);
    }

    public function test_fractional_isi_per_kemasan_computes_accurate_hpp_and_unit_cost(): void
    {
        $bahan = BahanBaku::query()->create([
            'nama_bahan' => 'Vanilla Pod Fractional',
            'kategori' => 'Flavor',
            'satuan' => 'gram',
            'nama_kemasan' => 'Sachet Mini',
            'isi_per_kemasan' => 0.5,
            'harga_beli' => 10000,
            'minimum_order_qty' => 1,
        ]);

        $kat = KategoriMenu::query()->create(['nama_kategori' => 'Specialty']);
        $menu = MenuProduk::query()->create([
            'kategori_menu_id' => $kat->kategori_menu_id,
            'nama_menu' => 'Vanilla Special',
            'harga_jual' => 35000,
        ]);
        $varian = VarianMenu::query()->create([
            'menu_id' => $menu->menu_id,
            'nama_varian' => 'Regular',
            'harga_tambahan' => 0,
        ]);
        ResepMenu::query()->create([
            'varian_id' => $varian->varian_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_bahan' => 0.25,
        ]);

        // 10.000 / 0.5 = 20.000 per satuan; 0.25 * 20.000 = 5.000
        $unitCosts = app(ReportService::class)->unitCosts();
        $this->assertEqualsWithDelta(20000.0, $unitCosts[$bahan->bahan_id], 0.01);

        $sync = app(AdminMasterSyncService::class);
        $this->assertEqualsWithDelta(5000.0, $sync->calculateVariantHpp($varian->fresh('resep.bahan')), 0.01);

        $catalogRow = collect($sync->ingredientCatalogPayload())->firstWhere('bahan_id', $bahan->bahan_id);
        $this->assertEqualsWithDelta(20000.0, $catalogRow['unit_cost'], 0.01);
    }

    public function test_report_service_stock_mutations_null_branch_excludes_dc_only_movements(): void
    {
        $cabang = $this->makeBranch();
        $dc = Dc::query()->create(['nama_dc' => 'DC Report', 'alamat' => 'Jl. DC']);

        $cabangBahan = BahanBaku::query()->create([
            'nama_bahan' => 'Gula Aren',
            'kategori' => 'Pemanis',
            'satuan' => 'ml',
            'nama_kemasan' => 'Botol',
            'isi_per_kemasan' => 1000,
            'harga_beli' => 30000,
            'minimum_order_qty' => 1,
        ]);
        $dcOnlyBahan = BahanBaku::query()->create([
            'nama_bahan' => 'Stok Khusus DC',
            'kategori' => 'Gudang',
            'satuan' => 'gram',
            'nama_kemasan' => 'Karung',
            'isi_per_kemasan' => 1000,
            'harga_beli' => 50000,
            'minimum_order_qty' => 1,
        ]);

        StockMovement::query()->create([
            'bahan_id' => $cabangBahan->bahan_id,
            'cabang_id' => $cabang->cabang_id,
            'dc_id' => null,
            'jenis_mutasi' => 'penerimaan_cabang',
            'jumlah' => 1000,
            'tanggal' => now(),
        ]);
        StockMovement::query()->create([
            'bahan_id' => $dcOnlyBahan->bahan_id,
            'cabang_id' => null,
            'dc_id' => $dc->dc_id,
            'jenis_mutasi' => 'penerimaan_dc',
            'jumlah' => 5000,
            'tanggal' => now(),
        ]);

        $rows = app(ReportService::class)->stockMutations(null);
        $names = array_column($rows, 'name');

        $this->assertContains('Gula Aren', $names);
        $this->assertNotContains('Stok Khusus DC', $names);
    }

    public function test_reports_reject_inverted_date_ranges(): void
    {
        $cabang = $this->makeBranch();
        $admin = $this->makeUser('admin');
        $manager = $this->makeUser('manager', $cabang->cabang_id);

        $this->actingAs($admin)
            ->getJson(route('admin.report', ['from' => '2026-12-10', 'to' => '2026-12-01']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);

        $futureFrom = now()->addDays(5)->toDateString();
        $this->actingAs($manager)
            ->getJson(route('manager.report', ['from' => $futureFrom]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    public function test_pos_cancel_rejects_settled_transaction_and_non_numeric_route_id(): void
    {
        $cabang = $this->makeBranch();
        $kasir = $this->makeUser('kasir', $cabang->cabang_id);

        $settled = TransaksiPenjualan::query()->create([
            'no_transaksi' => 'TRX-SETTLED-1',
            'cabang_id' => $cabang->cabang_id,
            'kasir_id' => $kasir->user_id,
            'tanggal' => now(),
            'total_bayar' => 25000,
            'status' => 'berhasil',
        ]);

        $this->actingAs($kasir)
            ->postJson(route('kasir.pos.cancel', $settled->transaksi_id))
            ->assertStatus(422);

        $this->assertSame('berhasil', $settled->fresh()->status);

        $this->actingAs($kasir)
            ->postJson('/kasir/pos/cancel/not-a-number')
            ->assertNotFound();
    }

    public function test_deactivated_user_receives_401_json_from_role_middleware(): void
    {
        $cabang = $this->makeBranch();
        $inactiveKasir = $this->makeUser('kasir', $cabang->cabang_id, 'nonaktif');

        $this->actingAs($inactiveKasir)
            ->getJson(route('kasir.pos.status', 1))
            ->assertStatus(401)
            ->assertJsonPath('message', 'Akun Anda nonaktif. Hubungi Admin.');
    }

    public function test_cabang_cannot_be_deleted_when_stock_movements_reference_it(): void
    {
        $cabang = $this->makeBranch('Cabang Mutasi');
        $admin = $this->makeUser('admin');
        $bahan = BahanBaku::query()->create([
            'nama_bahan' => 'Sirup Caramel',
            'kategori' => 'Sirup',
            'satuan' => 'ml',
            'nama_kemasan' => 'Botol',
            'isi_per_kemasan' => 750,
            'harga_beli' => 80000,
            'minimum_order_qty' => 1,
        ]);

        StockMovement::query()->create([
            'bahan_id' => $bahan->bahan_id,
            'cabang_id' => $cabang->cabang_id,
            'jenis_mutasi' => 'penjualan',
            'jumlah' => 20,
            'tanggal' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.cabang.destroy', $cabang->cabang_id))
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('cabang', ['cabang_id' => $cabang->cabang_id]);
    }
}
