<?php

namespace App\Services;

use App\Contracts\WhatsappOtpSender;
use App\Support\PhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pengirim OTP via WhatsApp Business Cloud API (Meta).
 *
 * Mengirim template AUTHENTICATION (preset "{{1}} is your verification code",
 * tombol COPY_CODE - riset K3/W3). Contoh payload resmi Meta: kode muncul
 * DUA KALI (body + button URL index 0, maks 15 karakter).
 *
 * Keamanan:
 * - Token & template hanya dari .env (tidak pernah dikodekan).
 * - Kode OTP tidak pernah masuk pesan exception/log.
 * - Gagal = RuntimeException -> OtpChannelManager mencoba kanal fallback.
 */
class CloudApiWhatsappOtpSender implements WhatsappOtpSender
{
    public function send(string $to, string $kode): void
    {
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');
        $token = (string) config('services.whatsapp.access_token');
        $template = (string) config('services.whatsapp.template_auth');

        if ($phoneNumberId === '' || $token === '' || $template === '') {
            throw new RuntimeException('Konfigurasi WhatsApp Cloud API belum lengkap.');
        }

        /*
         * Nomor wajib format internasional "+62..." (riset W1: tanpa "+",
         * country code bisnis ikut diprepend -> pesan salah kirim).
         */
        $tujuan = '+' . PhoneNumber::toInternational($to);

        try {
            $response = Http::withToken($token)->post($this->url($phoneNumberId), [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $tujuan,
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => 'id'],
                    'components' => [
                        [
                            'type' => 'body',
                            'parameters' => [
                                ['type' => 'text', 'text' => $kode],
                            ],
                        ],
                        [
                            'type' => 'button',
                            'sub_type' => 'url',
                            'index' => '0',
                            'parameters' => [
                                ['type' => 'text', 'text' => $kode],
                            ],
                        ],
                    ],
                ],
            ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Tidak dapat terhubung ke WhatsApp Cloud API.', 0, $e);
        }

        if ($response->failed()) {
            // Body tidak ikut dibawa: bisa memuat detail internal (prioritas 2).
            throw new RuntimeException('WhatsApp Cloud API menolak pesan (HTTP ' . $response->status() . ').');
        }
    }

    private function url(string $phoneNumberId): string
    {
        $base = rtrim((string) config('services.whatsapp.graph_url'), '/');
        $version = trim((string) config('services.whatsapp.graph_version'), '/');

        return "{$base}/{$version}/{$phoneNumberId}/messages";
    }
}
