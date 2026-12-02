<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_produk', function (Blueprint $table) {
            // Path file gambar di disk "public", contoh: menu-produk/abc123.jpg
            $table->string('gambar')->nullable()->after('emoji');
        });
    }

    public function down(): void
    {
        Schema::table('menu_produk', function (Blueprint $table) {
            $table->dropColumn('gambar');
        });
    }
};
