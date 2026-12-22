<?php

namespace App\Services\Otp;

use App\Contracts\SmsSender;
use App\Contracts\WhatsappOtpSender;
use App\Services\LogSmsSender;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Pemilih kanal OTP dengan fallback.
 *
 * Urutan kanal: `member.otp.channel` lalu `member.otp.fallback`.
 * - `whatsapp` : WhatsApp Cloud API (Meta) - langkah L9
 * - `sms`      : provider SMS nyata via kontrak SmsSender - langkah L10
 * - `log`      : HANYA lokal/development (ditolak di production, fail-closed)
 *
 * Jika semua kanal gagal, RuntimeException dilempar agar pemanggil bisa
 * menampilkan pesan ramah ke pengguna tanpa kebocoran detail internal.
 */
class OtpChannelManager
{
    public function __construct(
        private readonly SmsSender $sms,
        private readonly LogSmsSender $log,
        private readonly WhatsappOtpSender $whatsapp,
    ) {
    }

    /**
     * @return array{kanal: string, status: string}
     */
    public function kirim(string $tujuan, string $kode, string $konteks, int $ttlMenit): array
    {
        $urutan = array_values(array_unique(array_filter([
            (string) config('member.otp.channel', 'sms'),
            (string) config('member.otp.fallback', ''),
        ])));

        if ($urutan === []) {
            $urutan = ['sms'];
        }

        $kesalahan = [];

        foreach ($urutan as $kanal) {
            try {
                $this->kirimLewat($kanal, $tujuan, $kode, $konteks, $ttlMenit);

                return ['kanal' => $kanal, 'status' => 'terkirim'];
            } catch (Throwable $e) {
                $kesalahan[] = "{$kanal}: {$e->getMessage()}";

                // Nomor tujuan tidak boleh tampil utuh di log.
                Log::warning('Kanal OTP gagal', [
                    'kanal'   => $kanal,
                    'tujuan'  => PhoneNumber::mask($tujuan),
                    'konteks' => $konteks,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        throw new RuntimeException('Semua kanal OTP gagal: ' . implode('; ', $kesalahan));
    }

    private function kirimLewat(string $kanal, string $tujuan, string $kode, string $konteks, int $ttlMenit): void
    {
        if (app()->isProduction() && $kanal === 'log') {
            throw new RuntimeException('Kanal log tidak diizinkan di production.');
        }

        $pesan = "Kode verifikasi ibgrup Anda: {$kode}. Berlaku {$ttlMenit} menit. "
            . 'Jangan berikan kode ini kepada siapa pun.';

        match ($kanal) {
            'whatsapp' => $this->whatsapp->send($tujuan, $kode),
            'sms'      => $this->sms->send($tujuan, $pesan),
            'log'      => $this->log->send($tujuan, $pesan),
            default    => throw new RuntimeException("Kanal OTP tidak dikenal: {$kanal}."),
        };
    }
}
