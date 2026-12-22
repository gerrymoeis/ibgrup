<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Endpoint webhook WhatsApp Cloud API (L9a).
 *
 * Dua kewajiban (riset W0.5/W7):
 *  - GET  : verifikasi endpoint oleh Meta (hub.verify_token -> hub.challenge).
 *  - POST : autentikasi payload via X-Hub-Signature-256 (HMAC-SHA256 +
 *           App Secret) dan dedup — Meta bisa mengirim ulang event sampai
 *           7 hari sehingga event yang sama wajib hanya diproses sekali.
 */
class WebhookWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'app-secret-ujian';

    private const TOKEN = 'token-verifikasi-ujian';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.app_secret' => self::SECRET,
            'services.whatsapp.verify_token' => self::TOKEN,
        ]);
    }

    public function test_verifikasi_get_mengembalikan_challenge_bila_token_sah(): void
    {
        $this->call('GET', '/api/webhook/whatsapp', [
            'hub.mode' => 'subscribe',
            'hub.verify_token' => self::TOKEN,
            'hub.challenge' => '1234567890',
        ])->assertOk()->assertSeeText('1234567890');
    }

    public function test_verifikasi_get_ditolak_bila_token_salah(): void
    {
        $this->call('GET', '/api/webhook/whatsapp', [
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'token-salah',
            'hub.challenge' => '1234567890',
        ])->assertForbidden();
    }

    public function test_post_tanpa_signature_ditolak_dan_tidak_menyimpan_event(): void
    {
        $this->postJson('/api/webhook/whatsapp', $this->payloadStatus())
            ->assertUnauthorized();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_post_dengan_signature_salah_ditolak_dan_tidak_menyimpan_event(): void
    {
        $this->call(
            'POST',
            '/api/webhook/whatsapp',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=' . str_repeat('0', 64)],
            json_encode($this->payloadStatus()),
        )->assertUnauthorized();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_post_dengan_signature_sah_menyimpan_event(): void
    {
        $this->kirimWebhook($this->payloadStatus())->assertOk();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('webhook_events', [
            'event_id' => 'wamid.UJIAN-STATUS-1',
            'jenis' => 'status',
            'status_kirim' => 'delivered',
        ]);
    }

    public function test_event_duplikat_hanya_disimpan_sekali(): void
    {
        $payload = $this->payloadStatus();

        $this->kirimWebhook($payload)->assertOk();
        $this->kirimWebhook($payload)->assertOk();

        $this->assertDatabaseCount('webhook_events', 1);
    }

    public function test_pesan_masuk_juga_didedup_dengan_id_pesan(): void
    {
        $payload = $this->payloadPesanMasuk();

        $this->kirimWebhook($payload)->assertOk();
        $this->kirimWebhook($payload)->assertOk();

        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('webhook_events', [
            'event_id' => 'wamid.UJIAN-PESAN-1',
            'jenis' => 'pesan',
        ]);
    }

    /**
     * POST dengan signature valid tetapi body bukan JSON valid: tetap
     * dijawab 200 agar Meta tidak mengulang retry, tanpa menyimpan event.
     */
    public function test_body_rusak_dijawab_ok_tanpa_event(): void
    {
        $this->kirimWebhookRaw('bukan-json')->assertOk();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    private function kirimWebhook(array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->kirimWebhookRaw(json_encode($payload));
    }

    private function kirimWebhookRaw(string $body): \Illuminate\Testing\TestResponse
    {
        $signature = 'sha256=' . hash_hmac('sha256', $body, self::SECRET);

        return $this->call(
            'POST',
            '/api/webhook/whatsapp',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature],
            $body,
        );
    }

    private function payloadStatus(): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA-UJIAN',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['phone_number_id' => 'PNID-UJIAN'],
                        'statuses' => [[
                            'id' => 'wamid.UJIAN-STATUS-1',
                            'status' => 'delivered',
                            'timestamp' => '1766400000',
                            'recipient_id' => '6281234567890',
                        ]],
                    ],
                ]],
            ]],
        ];
    }

    private function payloadPesanMasuk(): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA-UJIAN',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['phone_number_id' => 'PNID-UJIAN'],
                        'contacts' => [['wa_id' => '6281234567890']],
                        'messages' => [[
                            'id' => 'wamid.UJIAN-PESAN-1',
                            'from' => '6281234567890',
                            'timestamp' => '1766400000',
                            'type' => 'text',
                            'text' => ['body' => 'halo'],
                        ]],
                    ],
                ]],
            ]],
        ];
    }
}
