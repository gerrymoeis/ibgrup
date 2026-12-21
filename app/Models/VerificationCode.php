<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'kanal',
    'tujuan',
    'kode_hash',
    'kedaluwarsa_pada',
    'dipakai_pada',
    'percobaan',
    'kanal_pengiriman',
    'status_kirim',
    'gagal_alasan',
    'dikirim_pada',
])]
class VerificationCode extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Nomor HP tujuan OTP tidak pernah tersimpan plaintext.
            'tujuan' => 'encrypted',
            'kedaluwarsa_pada' => 'datetime',
            'dipakai_pada' => 'datetime',
            'dikirim_pada' => 'datetime',
            'percobaan' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Kode yang masih berlaku: belum terpakai dan belum kedaluwarsa.
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query
            ->whereNull('dipakai_pada')
            ->where('kedaluwarsa_pada', '>', now());
    }
}
