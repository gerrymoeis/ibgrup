<?php

namespace Tests\Feature;

use App\Contracts\WhatsappOtpSender;
use App\Services\CloudApiWhatsappOtpSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Adapter pengirim OTP via WhatsApp Cloud API (L9b).
 *
 * Payload mengikuti contoh resmi Meta (authentication template COPY_CODE):
 * kode muncul DUA KALI (body + button URL index 0), nomor tujuan format
 * internasional `+62...`, dan kategori tagihan authentication.
 */
class WhatsappOtpSenderTest extends TestCase
{
    use RefreshDatabase;

    private const NOMOR = '+6281234567890';

    private const KODE = '482913';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.phone_number_id' => 'PNID-UJIAN',
            'services.whatsapp.access_token' => 'token-rahasia-uji',
            'services.whatsapp.template_auth' => 'ibgrup_verification_code',
            'services.whatsapp.graph_url' => 'https://graph.example.test',
            'services.whatsapp.graph_version' => 'v27.0',
        ]);
    }

    public function test_kirim_mengirim_template_auth_dengan_payload_resmi(): void
    {
        Http::fake([
            'graph.example.test/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.UJIAN']],
            ], 200),
        ]);

        $this->app->make(CloudApiWhatsappOtpSender::class)
            ->send(self::NOMOR, self::KODE);

        Http::assertSent(function ($request): bool {
            $payload = $request->data();

            return $request->url() === 'https://graph.example.test/v27.0/PNID-UJIAN/messages'
                && $request->hasHeader('Authorization', 'Bearer token-rahasia-uji')
                && $payload['messaging_product'] === 'whatsapp'
                && $payload['recipient_type'] === 'individual'
                && $payload['to'] === self::NOMOR
                && $payload['type'] === 'template'
                && $payload['template']['name'] === 'ibgrup_verification_code'
                && $payload['template']['language']['code'] === 'id'
                && $payload['template']['components'][0]['type'] === 'body'
                && $payload['template']['components'][0]['parameters'][0]['text'] === self::KODE
                && $payload['template']['components'][1]['type'] === 'button'
                && $payload['template']['components'][1]['sub_type'] === 'url'
                && $payload['template']['components'][1]['parameters'][0]['text'] === self::KODE;
        });
    }

    public function test_kirim_menormalkan_nomor_lokal_ke_format_internasional(): void
    {
        Http::fake(['graph.example.test/*' => Http::response([], 200)]);

        $this->app->make(CloudApiWhatsappOtpSender::class)
            ->send('081234567890', self::KODE);

        Http::assertSent(fn ($request): bool => $request->data()['to'] === self::NOMOR);
    }

    public function test_kirim_gagal_bila_konfigurasi_kosong(): void
    {
        config([
            'services.whatsapp.phone_number_id' => null,
            'services.whatsapp.access_token' => null,
            'services.whatsapp.template_auth' => null,
        ]);

        Http::fake();

        $this->expectException(\RuntimeException::class);

        $this->app->make(CloudApiWhatsappOtpSender::class)
            ->send(self::NOMOR, self::KODE);
    }

    public function test_kirim_gagal_bila_api_mengembalikan_error(): void
    {
        Http::fake([
            'graph.example.test/*' => Http::response([
                'error' => ['message' => 'OAuthException', 'code' => 100],
            ], 400),
        ]);

        $this->expectException(\RuntimeException::class);

        $this->app->make(CloudApiWhatsappOtpSender::class)
            ->send(self::NOMOR, self::KODE);
    }

    public function test_kirim_gagal_bila_jaringan_tidak_tersedia(): void
    {
        Http::fake(function (): \Illuminate\Http\Client\Response {
            throw new \Illuminate\Http\Client\ConnectionException('koneksi gagal');
        });

        $this->expectException(\RuntimeException::class);

        $this->app->make(CloudApiWhatsappOtpSender::class)
            ->send(self::NOMOR, self::KODE);
    }

    public function test_kontrak_terikat_ke_adapter_cloud_api(): void
    {
        $sender = $this->app->make(WhatsappOtpSender::class);

        $this->assertInstanceOf(CloudApiWhatsappOtpSender::class, $sender);
    }
}
