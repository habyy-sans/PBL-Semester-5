<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @return array<int, array{0: string, 1: array<int, string>, 2: string}>
     */
    private function indexDefinitions(): array
    {
        return [
            ['notifications', ['user_id', 'is_read'], 'notifications_user_read_index'],
            ['notifications', ['user_id', 'created_at'], 'notifications_user_created_index'],
            ['transaksi_penjualan', ['cabang_id', 'status', 'tanggal'], 'transaksi_cabang_status_tanggal_index'],
            ['transaksi_penjualan', ['kasir_id', 'tanggal'], 'transaksi_kasir_tanggal_index'],
            ['detail_transaksi', ['transaksi_id'], 'detail_transaksi_transaksi_index'],
            ['detail_transaksi', ['varian_id'], 'detail_transaksi_varian_index'],
            ['payments', ['transaksi_id'], 'payments_transaksi_index'],
            ['payments', ['gateway_order_id'], 'payments_gateway_order_index'],
            ['stock_movements', ['cabang_id', 'tanggal'], 'stock_movements_cabang_tanggal_index'],
            ['stock_movements', ['dc_id', 'tanggal'], 'stock_movements_dc_tanggal_index'],
            ['stock_movements', ['bahan_id', 'tanggal'], 'stock_movements_bahan_tanggal_index'],
            ['waste_log', ['cabang_id', 'tanggal'], 'waste_log_cabang_tanggal_index'],
            ['waste_log', ['bahan_id'], 'waste_log_bahan_index'],
            ['surat_jalan', ['cabang_id', 'status'], 'surat_jalan_cabang_status_index'],
            ['surat_jalan', ['dc_id', 'status'], 'surat_jalan_dc_status_index'],
            ['detail_surat_jalan', ['surat_jalan_id'], 'detail_sj_surat_jalan_index'],
            ['detail_surat_jalan', ['detail_draft_id'], 'detail_sj_detail_draft_index'],
            ['konfirmasi_penerimaan', ['surat_jalan_id'], 'konfirmasi_surat_jalan_index'],
            ['draft_instruksi', ['cabang_id', 'status'], 'draft_cabang_status_index'],
            ['detail_draft_instruksi', ['draft_id'], 'detail_draft_draft_index'],
            ['notifikasi_alert', ['cabang_id', 'tipe', 'status_baca'], 'notifikasi_alert_cabang_tipe_baca_index'],
            ['stok_dc', ['dc_id', 'jumlah_stok'], 'stok_dc_dc_qty_index'],
            ['pengguna', ['cabang_id'], 'pengguna_cabang_index'],
            ['pengguna', ['dc_id'], 'pengguna_dc_index'],
            ['menu_produk', ['kategori_menu_id'], 'menu_produk_kategori_index'],
            ['resep_menu', ['bahan_id'], 'resep_menu_bahan_index'],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexDefinitions() as [$tableName, $columns, $indexName]) {
            if (Schema::hasTable($tableName) && ! Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                    $table->index($columns, $indexName);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->indexDefinitions()) as [$tableName, $columns, $indexName]) {
            if (Schema::hasTable($tableName) && Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->dropIndex($indexName);
                });
            }
        }
    }
};
