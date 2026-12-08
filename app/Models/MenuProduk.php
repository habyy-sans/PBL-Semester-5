<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['kategori_menu_id', 'nama_menu', 'harga_jual', 'emoji', 'gambar'])]
class MenuProduk extends Model
{
    protected $table = 'menu_produk';

    protected $primaryKey = 'menu_id';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'harga_jual' => 'decimal:2',
        ];
    }

    /**
     * URL publik gambar menu, atau null kalau belum ada gambar.
     */
    public function getGambarUrlAttribute(): ?string
    {
        if (! $this->gambar) {
            return null;
        }

        $disk = config('filesystems.menu_image_disk');

        // Disk lokal: pakai asset() supaya mengikuti host yang sedang dipakai.
        if ($disk === 'public') {
            return asset('storage/'.ltrim($this->gambar, '/'));
        }

        // Disk cloud (Supabase Storage): URL publik dari bucket.
        return Storage::disk($disk)->url($this->gambar);
    }

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(KategoriMenu::class, 'kategori_menu_id');
    }

    public function varian(): HasMany
    {
        return $this->hasMany(VarianMenu::class, 'menu_id');
    }
}
