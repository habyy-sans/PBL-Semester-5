<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['surat_jalan_id', 'kepala_shift_id', 'tanggal_konfirmasi', 'kondisi'])]
class KonfirmasiPenerimaan extends Model
{
    protected $table = 'konfirmasi_penerimaan';

    protected $primaryKey = 'konfirmasi_id';

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tanggal_konfirmasi' => 'datetime',
        ];
    }

    public function suratJalan(): BelongsTo
    {
        return $this->belongsTo(SuratJalan::class, 'surat_jalan_id');
    }

    public function kepalaShift(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'kepala_shift_id');
    }

    /**
     * Ekstrak catatan per bahan dari kolom kondisi (format: "selisih: Nama: catatan; ...").
     *
     * @return array<string, string>
     */
    public static function parseItemNotes(?string $kondisi): array
    {
        if ($kondisi === null || ! preg_match('/^(?:selisih|baik): (.+)$/su', $kondisi, $matches)) {
            return [];
        }

        $notes = [];

        foreach (explode('; ', $matches[1]) as $part) {
            $pair = explode(': ', $part, 2);

            if (count($pair) === 2) {
                $notes[trim($pair[0])] = trim($pair[1]);
            }
        }

        return $notes;
    }
}
