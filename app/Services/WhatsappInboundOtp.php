<?php

namespace App\Services;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Validation\ValidationException;

/**
 * Pemrosesan pesan masuk WhatsApp untuk permintaan OTP (alur user-initiated,
 * arahan §3.2): user menekan tombol di web lalu mengirim pesan di chat WA-nya.
 *
 * Aturan (prioritas 2 - anti-abuse & anti-enumerasi):
 * - Hanya nomor terdaftar yang BELUM terverifikasi memicu pengiriman kode.
 * - Nomor tak dikenal / sudah terverifikasi: DIAM (jawaban tetap 200).
 * - Kuota OTP 4 lapis tetap berlaku; bila tercapai hanya dicatat diam-diam
 *   agar Meta tidak melakukan retry agresif.
 */
class WhatsappInboundOtp
{
    public function __construct(
        private readonly PhoneVerificationService $otp,
        private readonly ActivityLogger $activity,
    ) {
    }

    public function proses(array $pesan): void
    {
        $dari = trim((string) ($pesan['from'] ?? ''));

        if ($dari === '') {
            return;
        }

        // Format pesan WA: 62812... (tanpa +) -> format storage 0812...
        $user = User::where('phone', PhoneNumber::normalize($dari))->first();

        if ($user === null || $user->phone_verified_at !== null) {
            return;
        }

        try {
            $this->otp->kirim($user, 'phone');
        } catch (ValidationException $e) {
            // Cooldown/kuota tercapai: jangan gagalkan webhook (retry Meta
            // 7 hari tidak menyelesaikan kuota - justru memperparah).
            $this->activity->catat($user, 'otp_wa_ditahan', 'Kirim OTP via WA ditahan karena kuota', [
                'alasan' => mb_substr($e->errors()['phone'][0] ?? 'kuota', 0, 80),
            ]);
        }
    }
}
