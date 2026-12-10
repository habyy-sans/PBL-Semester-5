<?php

namespace Tests\Feature;

use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\Dc;
use App\Models\DetailDraftInstruksi;
use App\Models\DetailSuratJalan;
use App\Models\DraftInstruksi;
use App\Models\KategoriMenu;
use App\Models\MenuProduk;
use App\Models\Notification;
use App\Models\NotifikasiAlert;
use App\Models\Payment;
use App\Models\Pengguna;
use App\Models\ResepMenu;
use App\Models\StockMovement;
use App\Models\StokCabang;
use App\Models\StokDc;
use App\Models\SuratJalan;
use App\Models\TransaksiPenjualan;
use App\Models\VarianMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CleanupCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    private int $userSeq = 0;

    private function makeBranch(string $name = 'Cabang Utama'): Cabang
    {
        return Cabang::query()->create([
            'nama_cabang' => $name,
            'alamat' => 'Jl. Merdeka No. 1',
            'telepon' => '081234567890',
        ]);
    }

    private function makeDc(string $name = 'DC Pusat'): Dc
    {
        return Dc::query()->create([
            'nama_dc' => $name,
            'alamat' => 'Jl. Logistik No. 10',
            'telepon' => '081234567891',
        ]);
    }

    private function makeUser(string $roleKey, ?int $cabangId = null, ?int $dcId = null): Pengguna
    {
        $this->userSeq++;

        return Pengguna::query()->create([
            'nama_lengkap' => ucfirst($roleKey).' User '.$this->userSeq,
            'username' => "{$roleKey}.char.{$this->userSeq}",
            'email' => "{$roleKey}.char.{$this->userSeq}@kopsync.test",
            'password_hash' => Hash::make('password123'),
            'role' => config("menu.roles.{$roleKey}.db"),
            'cabang_id' => $cabangId,
            'dc_id' => $dcId,
            'status' => 'aktif',
        ]);
    }

    private function makeIngredient(string $name = 'Susu UHT', float $isi = 1000, int $moq = 2): BahanBaku
    {
        return BahanBaku::query()->create([
            'nama_bahan' => $name,
            'kategori' => 'Dairy',
            'satuan' => 'ml',
            'nama_kemasan' => 'Kotak',
            'isi_per_kemasan' => $isi,
            'harga_beli' => 18000,
            'minimum_order_qty' => $moq,
        ]);
    }

    private function makeMenuWithRecipe(BahanBaku $bahan, float $recipeQty = 200, float $price = 25000): MenuProduk
    {
        $kategori = KategoriMenu::query()->firstOrCreate(['nama_kategori' => 'Coffee']);
        $menu = MenuProduk::query()->create([
            'kategori_menu_id' => $kategori->kategori_menu_id,
            'nama_menu' => 'Latte Karakterisasi',
            'emoji' => '☕',
            'harga_jual' => $price,
        ]);
        $varian = VarianMenu::query()->create([
            'menu_id' => $menu->menu_id,
            'nama_varian' => 'Regular',
            'harga_tambahan' => 0,
        ]);
        ResepMenu::query()->create([
            'varian_id' => $varian->varian_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_bahan' => $recipeQty,
        ]);

        return $menu;
    }

    public function test_kasir_pos_and_history_endpoints_characterization(): void
    {
        $branch = $this->makeBranch();
        $kasir = $this->makeUser('kasir', $branch->cabang_id);
        $bahan = $this->makeIngredient('Susu Segar', 1000, 1);
        $menu = $this->makeMenuWithRecipe($bahan, 250, 20000);

        StokCabang::query()->create([
            'cabang_id' => $branch->cabang_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 1000,
            'stok_minimum' => 200,
        ]);

        $this->actingAs($kasir)
            ->get(route('kasir.pos'))
            ->assertOk()
            ->assertSee('Latte Karakterisasi');

        // Tunai insufficient cash -> 422
        $this->actingAs($kasir)
            ->postJson('/kasir/pos', [
                'items' => [['menu' => $menu->menu_id, 'qty' => 1]],
                'method' => 'tunai',
                'cash' => 10000,
            ])
            ->assertStatus(422);

        // Tunai happy path -> 200, stock deducted, change computed
        $this->actingAs($kasir)
            ->postJson('/kasir/pos', [
                'items' => [['menu' => $menu->menu_id, 'qty' => 2]],
                'method' => 'tunai',
                'cash' => 50000,
            ])
            ->assertOk()
            ->assertJsonPath('type', 'direct')
            ->assertJsonPath('total', 40000)
            ->assertJsonPath('change', 10000);

        $this->assertDatabaseHas('transaksi_penjualan', [
            'cabang_id' => $branch->cabang_id,
            'status' => 'berhasil',
            'total_bayar' => 40000,
        ]);

        $this->assertEqualsWithDelta(
            500.0,
            (float) StokCabang::query()->where('cabang_id', $branch->cabang_id)->value('jumlah_stok'),
            0.01
        );

        // Insufficient stock -> 422
        $this->actingAs($kasir)
            ->postJson('/kasir/pos', [
                'items' => [['menu' => $menu->menu_id, 'qty' => 3]],
                'method' => 'tunai',
                'cash' => 100000,
            ])
            ->assertStatus(422);

        // Pending transaction status & cancel
        $pending = TransaksiPenjualan::query()->create([
            'no_transaksi' => '#TRX-9999',
            'cabang_id' => $branch->cabang_id,
            'kasir_id' => $kasir->user_id,
            'tanggal' => now(),
            'total_bayar' => 20000,
            'status' => 'menunggu_pembayaran',
        ]);
        Payment::query()->create([
            'transaksi_id' => $pending->transaksi_id,
            'metode' => 'qris',
            'jumlah_dibayar' => 20000,
            'status' => 'menunggu_pembayaran',
        ]);

        $this->actingAs($kasir)
            ->getJson(route('kasir.pos.status', $pending->transaksi_id))
            ->assertOk()
            ->assertJsonPath('status', 'menunggu_pembayaran')
            ->assertJsonPath('no', '#TRX-9999');

        $this->actingAs($kasir)
            ->postJson(route('kasir.pos.cancel', $pending->transaksi_id))
            ->assertOk()
            ->assertJsonPath('status', 'batal');

        $this->assertSame('batal', $pending->fresh()->status);

        $this->actingAs($kasir)
            ->get(route('kasir.history'))
            ->assertOk()
            ->assertSee('#TRX-9999');
    }

    public function test_ic_stock_receiving_waste_and_mutation_pages_characterization(): void
    {
        $branch = $this->makeBranch();
        $ic = $this->makeUser('ic', $branch->cabang_id);
        $bahan = $this->makeIngredient('Biji Kopi', 500, 1);
        $this->makeMenuWithRecipe($bahan, 15, 22000);

        StokCabang::query()->create([
            'cabang_id' => $branch->cabang_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 500,
            'stok_minimum' => 100,
        ]);

        StockMovement::query()->create([
            'bahan_id' => $bahan->bahan_id,
            'cabang_id' => $branch->cabang_id,
            'jenis_mutasi' => 'penerimaan_cabang',
            'jumlah' => 500,
            'tanggal' => now(),
            'keterangan' => 'Initial stock',
        ]);

        $this->actingAs($ic)->get(route('ic.stock'))->assertOk();

        $stockDataResponse = $this->actingAs($ic)
            ->getJson(route('ic.stock.data'))
            ->assertOk();
        $this->assertStringContainsString('no-store', (string) $stockDataResponse->headers->get('Cache-Control'));
        $stockDataResponse->assertJsonCount(1);

        $this->actingAs($ic)->get(route('ic.receiving'))->assertOk();
        $this->actingAs($ic)->get(route('ic.waste'))->assertOk();
        $this->actingAs($ic)->getJson(route('ic.waste.items'))->assertOk()->assertJsonCount(1);
        $this->actingAs($ic)->getJson(route('ic.waste.menus'))->assertOk()->assertJsonCount(1);
        $this->actingAs($ic)->get(route('ic.mutation'))->assertOk();
    }

    public function test_manager_restock_report_and_alert_evaluate_characterization(): void
    {
        $branch = $this->makeBranch();
        $manager = $this->makeUser('manager', $branch->cabang_id);
        $bahan = $this->makeIngredient('Gula Aren', 500, 2);

        StokCabang::query()->create([
            'cabang_id' => $branch->cabang_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 100,
            'stok_minimum' => 400,
        ]);

        $this->actingAs($manager)->get(route('manager.restock'))->assertOk();

        // Generate automatic draft (MOQ 2 * 500 = 1000 base)
        $draftResp = $this->actingAs($manager)
            ->postJson(route('manager.restock.generate-automatic'))
            ->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('status', 'menunggu_persetujuan');

        $draftId = (int) $draftResp->json('draft_id');

        $this->actingAs($manager)
            ->getJson(route('manager.restock.draft'))
            ->assertOk()
            ->assertJsonPath('orders.0.id', $draftId);

        // Update draft to 3 packs (1500 base)
        $this->actingAs($manager)
            ->postJson(route('manager.restock.update-draft'), [
                'draft_id' => $draftId,
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diminta' => 1500],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('draft_id', $draftId);

        // Approve automatic draft
        $this->actingAs($manager)
            ->postJson(route('manager.restock.approve'), [
                'draft_id' => $draftId,
                'asal' => 'otomatis',
                'items' => [
                    ['bahan_id' => $bahan->bahan_id, 'qty_diminta' => 1500],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'disetujui');

        // Manager report HTML + CSV export
        $this->actingAs($manager)->get(route('manager.report'))->assertOk();
        $csvResp = $this->actingAs($manager)
            ->get(route('manager.report', ['export' => 1]))
            ->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));

        // Evaluate waste alert
        $alert = NotifikasiAlert::query()->create([
            'cabang_id' => $branch->cabang_id,
            'bahan_id' => $bahan->bahan_id,
            'tipe' => 'waste',
            'pesan' => 'Waste test',
            'status_baca' => false,
            'tanggal' => now(),
        ]);

        $this->actingAs($manager)
            ->postJson(route('manager.alert.evaluate', $alert->alert_id))
            ->assertOk();
        $this->assertTrue((bool) $alert->fresh()->status_baca);
    }

    public function test_dc_routes_and_cancellation_characterization(): void
    {
        $branch = $this->makeBranch();
        $dc = $this->makeDc();
        $dcUser = $this->makeUser('dc', dcId: $dc->dc_id);
        $bahan = $this->makeIngredient('Coklat Bubuk', 500, 1);

        StokCabang::query()->create([
            'cabang_id' => $branch->cabang_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 100,
            'stok_minimum' => 200,
        ]);
        StokDc::query()->create([
            'dc_id' => $dc->dc_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 1000,
            'stok_minimum' => 200,
        ]);

        $this->actingAs($dcUser)->get(route('dc.stock'))->assertOk();
        $this->actingAs($dcUser)->get(route('dc.order'))->assertOk();
        $this->actingAs($dcUser)->get(route('dc.shipment'))->assertOk();
        $this->actingAs($dcUser)->get(route('dc.stok-dc.index'))->assertOk();

        // Cancel a prepared SuratJalan linked to a draft
        $draft = DraftInstruksi::query()->create([
            'cabang_id' => $branch->cabang_id,
            'asal' => 'manual',
            'status' => 'selesai',
            'dibuat_pada' => now(),
        ]);
        $detailDraft = DetailDraftInstruksi::query()->create([
            'draft_id' => $draft->draft_id,
            'bahan_id' => $bahan->bahan_id,
            'qty_diminta' => 500,
        ]);
        $sj = SuratJalan::query()->create([
            'cabang_id' => $branch->cabang_id,
            'dc_id' => $dc->dc_id,
            'diterbitkan_oleh' => $dcUser->user_id,
            'tanggal_kirim' => now(),
            'status' => 'disiapkan',
        ]);
        DetailSuratJalan::query()->create([
            'surat_jalan_id' => $sj->surat_jalan_id,
            'bahan_id' => $bahan->bahan_id,
            'detail_draft_id' => $detailDraft->detail_draft_id,
            'qty_dikirim' => 500,
        ]);

        $this->actingAs($dcUser)
            ->postJson(route('dc.shipment.batalkan', $sj->surat_jalan_id), ['alasan' => 'Salah kirim'])
            ->assertOk()
            ->assertJsonPath('status', 'dibatalkan')
            ->assertJsonPath('draft_status', 'disetujui');

        $this->assertEqualsWithDelta(
            1500.0,
            (float) StokDc::query()->where('dc_id', $dc->dc_id)->where('bahan_id', $bahan->bahan_id)->value('jumlah_stok'),
            0.01
        );

        // DC Stok-DC CRUD + addStock
        $this->actingAs($dcUser)->post(route('dc.bahan-baku.store'), [
            'nama_bahan' => 'Sirup Vanilla',
            'kategori' => 'Sirup',
            'satuan' => 'ml',
            'nama_kemasan' => 'Botol',
            'isi_per_kemasan' => 750,
            'harga_beli' => 85000,
            'stok_awal' => 1500,
            'stok_minimum' => 750,
        ])->assertRedirect();

        $sirup = BahanBaku::query()->where('nama_bahan', 'Sirup Vanilla')->firstOrFail();

        $this->actingAs($dcUser)->put(route('dc.bahan-baku.update', $sirup->bahan_id), [
            'nama_bahan' => 'Sirup Vanilla Premium',
            'kategori' => 'Sirup',
            'satuan' => 'ml',
            'nama_kemasan' => 'Botol',
            'isi_per_kemasan' => 750,
            'harga_beli' => 90000,
        ])->assertRedirect();

        $this->actingAs($dcUser)->post(route('dc.stok-dc.add-stock', $sirup->bahan_id), [
            'jumlah' => 750,
        ])->assertRedirect();

        $this->assertEqualsWithDelta(
            2250.0,
            (float) StokDc::query()->where('dc_id', $dc->dc_id)->where('bahan_id', $sirup->bahan_id)->value('jumlah_stok'),
            0.01
        );

        // DC mutation routes (without keyword filter pre-Batch 8)
        $this->actingAs($dcUser)->get(route('dc.mutation'))->assertOk();
        $this->actingAs($dcUser)
            ->post(route('dc.mutation.filter'), ['jenis_mutasi' => 'penerimaan_dc'])
            ->assertRedirect(route('dc.mutation'));
        $this->actingAs($dcUser)
            ->post(route('dc.mutation.reset'))
            ->assertRedirect(route('dc.mutation'));
    }

    public function test_notifications_admin_redirect_and_seeder_characterization(): void
    {
        $branch = $this->makeBranch();
        $manager = $this->makeUser('manager', $branch->cabang_id);
        $admin = $this->makeUser('admin');

        Notification::query()->create([
            'user_id' => $manager->user_id,
            'cabang_id' => $branch->cabang_id,
            'type' => 'approval',
            'title' => 'Draft #RS-0001',
            'description' => 'Menunggu',
            'reference_type' => 'draft_instruksi',
            'reference_id' => 1,
            'dedupe_key' => 'char:1',
            'is_read' => false,
        ]);

        $this->actingAs($manager)
            ->getJson(route('notifications.unread-count'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $this->actingAs($manager)
            ->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($admin)
            ->get(route('admin.index'))
            ->assertRedirect(route('admin.dashboard'));

        // Ensure DatabaseSeeder works cleanly with config/demo.php
        $this->seed();
        $this->assertGreaterThan(0, BahanBaku::query()->count());
        $this->assertGreaterThan(0, MenuProduk::query()->count());
        $this->assertGreaterThan(0, Pengguna::query()->count());
        $this->assertGreaterThan(0, StokCabang::query()->count());
        $this->assertGreaterThan(0, StokDc::query()->count());
    }
}
