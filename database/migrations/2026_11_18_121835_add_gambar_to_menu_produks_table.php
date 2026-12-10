<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_produk', function (Blueprint $table) {
            // Hapus kolom emoji jika ada
            if (Schema::hasColumn('menu_produk', 'emoji')) {
                $table->dropColumn('emoji');
            }
            // Tambah kolom gambar (nullable agar data lama tidak error)
            $table->string('gambar')->nullable()->after('harga_jual');
        });
    }

    public function down(): void
    {
        Schema::table('menu_produk', function (Blueprint $table) {
            $table->dropColumn('gambar');
            $table->string('emoji', 16)->nullable()->after('harga_jual');
        });
    }
};