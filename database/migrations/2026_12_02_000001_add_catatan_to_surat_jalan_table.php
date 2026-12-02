<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('surat_jalan') && ! Schema::hasColumn('surat_jalan', 'catatan')) {
            Schema::table('surat_jalan', function (Blueprint $table): void {
                $table->text('catatan')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('surat_jalan') && Schema::hasColumn('surat_jalan', 'catatan')) {
            Schema::table('surat_jalan', function (Blueprint $table): void {
                $table->dropColumn('catatan');
            });
        }
    }
};
