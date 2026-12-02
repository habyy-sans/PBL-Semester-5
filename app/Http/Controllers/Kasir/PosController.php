<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Models\DetailTransaksi;
use App\Models\MenuProduk;
use App\Models\Payment;
use App\Models\StokCabang;
use App\Models\TransaksiPenjualan;
use App\Services\CatalogService;
use App\Services\MidtransService;
use App\Services\OrderSettlementService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly MidtransService $midtrans,
        private readonly OrderSettlementService $settlement,
    ) {}

    /**
     * Halaman Kasir (POS).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $cabangId = $user->cabang_id;

        $nextTrxId = (TransaksiPenjualan::query()->max('transaksi_id') ?? 0) + 1;
        $activeTrxNo = sprintf('#TRX-%04d', $nextTrxId);

        return view('kasir.pos.index', [
            'items' => (object) $this->catalog->items($cabangId),
            'menus' => (object) $this->catalog->menus(),
            'activeTrxNo' => $activeTrxNo,
        ]);
    }

    /**
     * Proses pembayaran POS:
     * - Tunai / Debit: langsung selesai (settle)
     * - QRIS: dibuatkan tagihan Direct QRIS Midtrans (pending) dan mengembalikan QR Code
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu' => ['required', 'integer', 'exists:menu_produk,menu_id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999'],
            'method' => ['required', 'in:tunai,qris,debit'],
            'cash' => ['nullable', 'integer', 'min:0'],
        ]);

        $user = $request->user();

        try {
            return $this->processPayment($data, $user);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first(),
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('POS transaction error', [
                'cabang_id' => $user?->cabang_id,
                'user_id' => $user?->user_id,
                'exception' => $e,
            ]);

            return response()->json([
                'message' => 'Terjadi kesalahan internal saat memproses transaksi.',
            ], 500);
        }
    }

    /**
     * Cek status pembayaran untuk polling frontend kasir saat menunggu QRIS.
     */
    public function status(Request $request, int $id): JsonResponse
    {
        $transaksi = TransaksiPenjualan::query()
            ->where('cabang_id', $request->user()->cabang_id)
            ->with('pembayaran')
            ->findOrFail($id);

        $cuts = [];

        // Jika transaksi masih menunggu pembayaran dan Midtrans sudah terhubung,
        // cek langsung ke Midtrans API sebagai proteksi jika webhook tertunda
        if ($transaksi->status === 'menunggu_pembayaran' && $transaksi->pembayaran?->gateway_order_id) {
            $midtransStatus = $this->midtrans->checkStatus($transaksi->pembayaran->gateway_order_id);

            if ($midtransStatus) {
                $status = $midtransStatus['transaction_status'] ?? '';
                $fraud = $midtransStatus['fraud_status'] ?? 'accept';

                if ($status === 'settlement' || ($status === 'capture' && $fraud === 'accept')) {
                    $settleResult = $this->settlement->settle($transaksi, $midtransStatus['transaction_id'] ?? null);
                    $cuts = $settleResult['cuts'] ?? [];
                    $transaksi->refresh();
                } elseif (in_array($status, ['cancel', 'deny', 'expire'], true)) {
                    DB::transaction(function () use ($transaksi, $status): void {
                        $lockedTx = TransaksiPenjualan::query()
                            ->with('pembayaran')
                            ->lockForUpdate()
                            ->find($transaksi->transaksi_id);

                        if (! $lockedTx || $lockedTx->status !== 'menunggu_pembayaran') {
                            return;
                        }

                        $lockedTx->update([
                            'status' => 'batal',
                            'alasan_batal' => 'Midtrans: status '.$status,
                        ]);
                        $lockedTx->pembayaran?->update(['status' => 'batal']);
                    });

                    $transaksi->refresh();
                }
            }
        }

        return response()->json([
            'transaksi_id' => $transaksi->transaksi_id,
            'no' => $transaksi->no_transaksi,
            'status' => $transaksi->status,
            'total' => (float) $transaksi->total_bayar,
            'cuts' => $cuts,
        ]);
    }

    /**
     * Batalkan transaksi pending (misal pelanggan batal bayar QRIS).
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            $transaksi = TransaksiPenjualan::query()
                ->with('pembayaran')
                ->where('cabang_id', $request->user()->cabang_id)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($transaksi->status === 'berhasil') {
                return response()->json([
                    'message' => 'Transaksi sudah berhasil dan tidak dapat dibatalkan.',
                ], 422);
            }

            if ($transaksi->status === 'menunggu_pembayaran') {
                $transaksi->update([
                    'status' => 'batal',
                    'alasan_batal' => 'Dibatalkan oleh kasir di kasir POS',
                ]);

                $transaksi->pembayaran?->update(['status' => 'batal']);
            }

            return response()->json([
                'status' => $transaksi->status,
                'no' => $transaksi->no_transaksi,
            ]);
        });
    }

    private function processPayment(array $data, $user): JsonResponse
    {
        return DB::transaction(function () use ($data, $user) {
            $menuIds = collect($data['items'])->pluck('menu')->unique()->all();
            $menus = MenuProduk::query()
                ->whereIn('menu_id', $menuIds)
                ->with(['varian.resep.bahan'])
                ->get()
                ->keyBy('menu_id');

            $neededBahanIds = [];
            foreach ($menus as $menu) {
                $var = $menu->varian->first();
                if ($var) {
                    foreach ($var->resep as $r) {
                        $neededBahanIds[$r->bahan_id] = true;
                    }
                }
            }

            // Validasi ketersediaan stok bahan baku
            $stokMap = StokCabang::query()
                ->where('cabang_id', $user->cabang_id)
                ->whereIn('bahan_id', array_keys($neededBahanIds))
                ->orderBy('bahan_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('bahan_id');

            $usage = [];
            $usageMeta = [];
            $total = 0;

            foreach ($data['items'] as $line) {
                $menu = $menus->get($line['menu']);
                $varian = $menu?->varian->first();

                if ($varian === null) {
                    throw ValidationException::withMessages([
                        'items' => 'Menu belum punya varian/resep.',
                    ]);
                }

                $total += ((float) $menu->harga_jual + (float) ($varian->harga_tambahan ?? 0)) * $line['qty'];

                foreach ($varian->resep as $resep) {
                    $usage[$resep->bahan_id] = ($usage[$resep->bahan_id] ?? 0)
                        + (float) $resep->jumlah_bahan * $line['qty'];
                    $usageMeta[$resep->bahan_id] = $resep->bahan;
                }
            }

            // Validasi kecukupan stok
            foreach ($usage as $bahanId => $amount) {
                $stok = $stokMap->get($bahanId);

                if ($stok === null || (float) $stok->jumlah_stok < $amount) {
                    $nama = $usageMeta[$bahanId]->nama_bahan ?? "Bahan #{$bahanId}";
                    $sisa = $stok !== null ? (float) $stok->jumlah_stok : 0.0;

                    throw ValidationException::withMessages([
                        'items' => "Stok $nama tidak cukup (sisa $sisa, dibutuhkan $amount).",
                    ]);
                }
            }

            if ($data['method'] === 'tunai' && (int) ($data['cash'] ?? 0) < $total) {
                throw ValidationException::withMessages([
                    'cash' => 'Uang diterima kurang dari total belanja.',
                ]);
            }

            // 1. Catat Transaksi Penjualan (status menunggu_pembayaran terlebih dahulu)
            $isQris = $data['method'] === 'qris';

            $transaksi = TransaksiPenjualan::query()->create([
                'cabang_id' => $user->cabang_id,
                'kasir_id' => $user->user_id,
                'tanggal' => now(),
                'total_bayar' => $total,
                'status' => 'menunggu_pembayaran',
            ]);

            $transaksi->forceFill([
                'no_transaksi' => sprintf('#TRX-%04d', $transaksi->transaksi_id),
            ])->saveOrFail();

            // 2. Simpan Detail Item
            foreach ($data['items'] as $line) {
                $menu = $menus->get($line['menu']);
                $varian = $menu->varian->first();
                $harga = (float) $menu->harga_jual + (float) ($varian->harga_tambahan ?? 0);

                DetailTransaksi::query()->create([
                    'transaksi_id' => $transaksi->transaksi_id,
                    'varian_id' => $varian->varian_id,
                    'qty' => $line['qty'],
                    'harga_satuan' => $harga,
                    'subtotal' => $harga * $line['qty'],
                ]);
            }

            // 3. Penanganan Pembayaran QRIS vs Tunai/Debit
            if ($isQris) {
                $gatewayOrderId = sprintf('TRX-%04d-%d', $transaksi->transaksi_id, time());

                // Minta tagihan Direct QRIS ke Midtrans
                $qrisResponse = $this->midtrans->createQrisTransaction($gatewayOrderId, (int) $total);

                Payment::query()->create([
                    'transaksi_id' => $transaksi->transaksi_id,
                    'metode' => 'qris',
                    'gateway_order_id' => $gatewayOrderId,
                    'gateway_transaction_id' => $qrisResponse['transaction_id'] ?? null,
                    'status' => 'pending',
                ]);

                return response()->json([
                    'type' => 'qris',
                    'status' => 'pending',
                    'transaksi_id' => $transaksi->transaksi_id,
                    'no' => $transaksi->no_transaksi,
                    'order_id' => $gatewayOrderId,
                    'total' => $total,
                    'qr_url' => $qrisResponse['qr_url'],
                    'qr_string' => $qrisResponse['qr_string'],
                    'is_mock' => $qrisResponse['is_mock'] ?? false,
                ]);
            }

            // Tunai / Debit: Langsung diproses dan diselesaikan
            $cash = $data['method'] === 'tunai' ? (int) $data['cash'] : null;

            Payment::query()->create([
                'transaksi_id' => $transaksi->transaksi_id,
                'metode' => $data['method'],
                'status' => 'berhasil',
                'paid_at' => now(),
                'jumlah_diterima' => $cash,
                'kembalian' => $cash !== null ? $cash - $total : null,
            ]);

            // Potong stok dan notifikasi
            $settleResult = $this->settlement->settle($transaksi);

            return response()->json([
                'type' => 'direct',
                'no' => $transaksi->no_transaksi,
                'total' => $total,
                'change' => $cash !== null ? $cash - $total : 0,
                'cuts' => $settleResult['cuts'],
            ]);
        });
    }
}
