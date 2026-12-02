<?php

namespace Tests\Feature;

use App\Models\BahanBaku;
use App\Models\Cabang;
use App\Models\DetailTransaksi;
use App\Models\KategoriMenu;
use App\Models\MenuProduk;
use App\Models\Payment;
use App\Models\Pengguna;
use App\Models\ResepMenu;
use App\Models\StokCabang;
use App\Models\TransaksiPenjualan;
use App\Models\VarianMenu;
use App\Services\OrderSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SecurityBugfixTest extends TestCase
{
    use RefreshDatabase;

    private string $serverKey = 'SB-Mid-server-test-secret-key';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.midtrans.server_key' => $this->serverKey,
            'services.midtrans.client_key' => 'SB-Mid-client-test',
            'services.midtrans.is_production' => false,
        ]);
    }

    private function makeBranch(): Cabang
    {
        return Cabang::query()->create([
            'nama_cabang' => 'Cabang Keamanan',
            'alamat' => 'Jl. Sudirman',
            'telepon' => '08111111111',
        ]);
    }

    private function makeKasir(?int $cabangId): Pengguna
    {
        return Pengguna::query()->create([
            'nama_lengkap' => 'Kasir Keamanan',
            'username' => 'kasir.sec.'.uniqid(),
            'email' => 'kasir.sec.'.uniqid().'@kopsync.test',
            'password_hash' => Hash::make('password123'),
            'role' => config('menu.roles.kasir.db'),
            'cabang_id' => $cabangId,
            'status' => 'aktif',
        ]);
    }

    private function makePendingQrisOrder(Cabang $cabang, Pengguna $kasir, float $total = 25000, string $gatewayTxId = ''): TransaksiPenjualan
    {
        $tx = TransaksiPenjualan::query()->create([
            'no_transaksi' => 'TRX-SEC-'.uniqid(),
            'cabang_id' => $cabang->cabang_id,
            'kasir_id' => $kasir->user_id,
            'tanggal' => now(),
            'total_bayar' => $total,
            'status' => 'menunggu_pembayaran',
        ]);

        Payment::query()->create([
            'transaksi_id' => $tx->transaksi_id,
            'metode' => 'qris',
            'gateway_order_id' => $tx->no_transaksi,
            'gateway_transaction_id' => $gatewayTxId !== '' ? $gatewayTxId : null,
            'status' => 'pending',
            'jumlah_diterima' => $total,
            'kembalian' => 0,
        ]);

        return $tx;
    }

    public function test_webhook_rejects_forged_pending_signature_even_if_remote_status_is_200(): void
    {
        $cabang = $this->makeBranch();
        $kasir = $this->makeKasir($cabang->cabang_id);
        $tx = $this->makePendingQrisOrder($cabang, $kasir, 25000);

        Http::fake([
            'api.sandbox.midtrans.com/*' => Http::response([
                'order_id' => $tx->no_transaksi,
                'status_code' => '200',
                'signature_key' => 'legitimate-different-remote-signature',
            ], 200),
        ]);

        $response = $this->postJson(route('midtrans.webhook'), [
            'order_id' => $tx->no_transaksi,
            'status_code' => '201',
            'gross_amount' => '25000.00',
            'signature_key' => 'forged-signature',
            'transaction_status' => 'settlement',
        ]);

        $response->assertStatus(403);
        $this->assertSame('menunggu_pembayaran', $tx->fresh()->status);
    }

    public function test_webhook_rejects_path_traversal_order_id_without_outbound_http(): void
    {
        Http::fake();

        $response = $this->postJson(route('midtrans.webhook'), [
            'order_id' => '../v2/evil',
            'status_code' => '200',
            'gross_amount' => '25000.00',
            'signature_key' => 'forged-signature',
            'transaction_status' => 'settlement',
        ]);

        $response->assertStatus(403);
        Http::assertNothingSent();
    }

    public function test_webhook_rejects_gross_amount_mismatch_even_with_valid_signature(): void
    {
        $cabang = $this->makeBranch();
        $kasir = $this->makeKasir($cabang->cabang_id);
        $tx = $this->makePendingQrisOrder($cabang, $kasir, 25000);

        $signature = hash('sha512', $tx->no_transaksi.'200'.'1.00'.$this->serverKey);

        $response = $this->postJson(route('midtrans.webhook'), [
            'order_id' => $tx->no_transaksi,
            'status_code' => '200',
            'gross_amount' => '1.00',
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Invalid gross amount');

        $this->assertSame('menunggu_pembayaran', $tx->fresh()->status);
    }

    public function test_webhook_settles_valid_payment_and_cancels_atomically(): void
    {
        $cabang = $this->makeBranch();
        $kasir = $this->makeKasir($cabang->cabang_id);
        $bahan = BahanBaku::query()->create([
            'nama_bahan' => 'Espresso Blend',
            'kategori' => 'Kopi',
            'satuan' => 'gram',
            'nama_kemasan' => 'Pack',
            'isi_per_kemasan' => 1000,
            'harga_beli' => 150000,
            'minimum_order_qty' => 1,
        ]);
        StokCabang::query()->create([
            'cabang_id' => $cabang->cabang_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_stok' => 500,
            'stok_minimum' => 100,
        ]);
        $kat = KategoriMenu::query()->create(['nama_kategori' => 'Coffee']);
        $menu = MenuProduk::query()->create([
            'kategori_menu_id' => $kat->kategori_menu_id,
            'nama_menu' => 'Espresso',
            'harga_jual' => 25000,
        ]);
        $varian = VarianMenu::query()->create([
            'menu_id' => $menu->menu_id,
            'nama_varian' => 'Single',
            'harga_tambahan' => 0,
        ]);
        ResepMenu::query()->create([
            'varian_id' => $varian->varian_id,
            'bahan_id' => $bahan->bahan_id,
            'jumlah_bahan' => 20,
        ]);

        $settleTx = $this->makePendingQrisOrder($cabang, $kasir, 25000);
        DetailTransaksi::query()->create([
            'transaksi_id' => $settleTx->transaksi_id,
            'varian_id' => $varian->varian_id,
            'qty' => 1,
            'harga_satuan' => 25000,
            'subtotal' => 25000,
        ]);

        $validSig = hash('sha512', $settleTx->no_transaksi.'200'.'25000.00'.$this->serverKey);
        $this->postJson(route('midtrans.webhook'), [
            'order_id' => $settleTx->no_transaksi,
            'status_code' => '200',
            'gross_amount' => '25000.00',
            'signature_key' => $validSig,
            'transaction_status' => 'settlement',
            'transaction_id' => 'gw-tx-001',
        ])->assertOk();

        $this->assertSame('berhasil', $settleTx->fresh()->status);

        // Cancel transaction matched by no_transaksi (gateway_order_id differs)
        $cancelTx = TransaksiPenjualan::query()->create([
            'no_transaksi' => 'TRX-CANCEL-'.uniqid(),
            'cabang_id' => $cabang->cabang_id,
            'kasir_id' => $kasir->user_id,
            'tanggal' => now(),
            'total_bayar' => 30000,
            'status' => 'menunggu_pembayaran',
        ]);
        $cancelPayment = Payment::query()->create([
            'transaksi_id' => $cancelTx->transaksi_id,
            'metode' => 'qris',
            'gateway_order_id' => null,
            'status' => 'pending',
            'jumlah_diterima' => 30000,
            'kembalian' => 0,
        ]);

        $cancelSig = hash('sha512', $cancelTx->no_transaksi.'202'.'30000.00'.$this->serverKey);
        $this->postJson(route('midtrans.webhook'), [
            'order_id' => $cancelTx->no_transaksi,
            'status_code' => '202',
            'gross_amount' => '30000.00',
            'signature_key' => $cancelSig,
            'transaction_status' => 'expire',
        ])->assertOk();

        $this->assertSame('batal', $cancelTx->fresh()->status);
        $this->assertSame('batal', $cancelPayment->fresh()->status);
    }

    public function test_simulate_endpoint_enforces_environment_cabang_and_sandbox_status(): void
    {
        $cabang = $this->makeBranch();
        $kasir = $this->makeKasir($cabang->cabang_id);
        $tx = $this->makePendingQrisOrder($cabang, $kasir, 25000, 'gw-real-tx-123');

        config(['services.midtrans.is_production' => true]);
        $this->actingAs($kasir)
            ->postJson(route('kasir.pos.simulate', $tx->transaksi_id))
            ->assertStatus(403);

        config(['services.midtrans.is_production' => false]);
        $unassignedKasir = $this->makeKasir(null);
        $this->actingAs($unassignedKasir)
            ->postJson(route('kasir.pos.simulate', $tx->transaksi_id))
            ->assertStatus(403);

        Http::fake([
            'simulator.sandbox.midtrans.com/*' => Http::response('down', 500),
        ]);

        $this->actingAs($kasir)
            ->postJson(route('kasir.pos.simulate', $tx->transaksi_id))
            ->assertStatus(502);
    }

    public function test_pos_store_redacts_internal_exception_details_on_500(): void
    {
        $cabang = $this->makeBranch();
        $kasir = $this->makeKasir($cabang->cabang_id);
        $kat = KategoriMenu::query()->create(['nama_kategori' => 'Coffee']);
        $menu = MenuProduk::query()->create([
            'kategori_menu_id' => $kat->kategori_menu_id,
            'nama_menu' => 'Americano',
            'harga_jual' => 20000,
        ]);
        $varian = VarianMenu::query()->create([
            'menu_id' => $menu->menu_id,
            'nama_varian' => 'Regular',
            'harga_tambahan' => 0,
        ]);

        $this->mock(OrderSettlementService::class, function ($mock): void {
            $mock->shouldReceive('settle')
                ->andThrow(new RuntimeException('SQLSTATE[42P01]: secret schema leak'));
        });

        $response = $this->actingAs($kasir)->postJson('/kasir/pos', [
            'method' => 'tunai',
            'cash' => 50000,
            'items' => [
                ['menu' => $menu->menu_id, 'qty' => 1],
            ],
        ]);

        $response->assertStatus(500);
        $message = (string) $response->json('message');
        $this->assertStringNotContainsString('SQLSTATE', $message);
        $this->assertStringNotContainsString('secret schema leak', $message);
    }
}
