<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Event masuk dari webhook WhatsApp Cloud API.
 *
 * Menyimpan mentah (payload) untuk audit + menjadi penanda dedup:
 * event_id unik sehingga retry Meta (s/d 7 hari) tidak diproses ulang.
 */
class WebhookEvent extends Model
{
    protected $fillable = [
        'event_id',
        'jenis',
        'status_kirim',
        'payload',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
