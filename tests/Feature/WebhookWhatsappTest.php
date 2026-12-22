<?php

namespace Tests\Feature;

use App\Contracts\WhatsappOtpSender;
use App\Models\User;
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

    /*
     * ---------------------------------------------------------------
     * Alur user-initiated (arahan §3.2): pesan masuk dari nomor user
     * yang BELUM terverifikasi memicu pengiriman OTP template auth.
     * ---------------------------------------------------------------
     */

    /** @var list<array{to: string, kode: string}> */
    private array $kirimWa = [];

    public function test_pesan_masuk_dari_nomor_user_terdaftar_memicu_pengiriman_otp(): void
    {
        User::factory()->create(['phone' => '081234567890']);
        $this->pasangPengirimWa();

        $this->kirimWebhook($this->payloadPesanMasuk())->assertOk();

        $this->assertCount(1, $this->kirimWa);
        // Format masuk kontrak = bentuk internal (08...); adapter Cloud API
        // yang menormalkan ke +62... (diuji di WhatsappOtpSenderTest).
        $this->assertSame('081234567890', $this->kirimWa[0]['to']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->kirimWa[0]['kode']);
        $this->assertDatabaseHas('verification_codes', ['kanal' => 'phone']);
    }

    public function test_pesan_masuk_dari_nomor_tidak_dikenal_diam_dan_tetap_ok(): void
    {
        $this->pasangPengirimWa();

        $this->kirimWebhook($this->payloadPesanMasuk())->assertOk();

        $this->assertCount(0, $this->kirimWa);
        $this->assertDatabaseCount('verification_codes', 0);
    }

    public function test_pesan_masuk_dari_nomor_sudah_terverifikasi_diam_dan_tetap_ok(): void
    {
        User::factory()->create([
            'phone' => '081234567890',
            'phone_verified_at' => now(),
        ]);
        $this->pasangPengirimWa();

        $this->kirimWebhook($this->payloadPesanMasuk())->assertOk();

        $this->assertCount(0, $this->kirimWa);
        $this->assertDatabaseCount('verification_codes', 0);
    }

    public function test_event_duplikat_tidak_mengirim_otp_kedua_kali(): void
    {
        User::factory()->create(['phone' => '081234567890']);
        $this->pasangPengirimWa();

        $payload = $this->payloadPesanMasuk();
        $this->kirimWebhook($payload)->assertOk();
        $this->kirimWebhook($payload)->assertOk();

        $this->assertCount(1, $this->kirimWa, 'Retry Meta (s/d 7 hari) tidak boleh mengirim ulang kode.');
    }

    /**
     * Kuota OTP tercapai (cooldown) saat pesan masuk: tetap jawab 200
     * agar Meta tidak retry agresif, tanpa pengiriman kedua.
     */
    public function test_kuota_otp_tercapai_tetap_dijawab_ok_tanpa_gagal(): void
    {
        User::factory()->create(['phone' => '081234567890']);
        $this->pasangPengirimWa();

        $this->kirimWebhook($this->payloadPesanMasuk())->assertOk();

        // Pesan kedua dengan ID berbeda (bukan duplikat) tepat setelahnya.
        $kedua = $this->payloadPesanMasuk();
        $kedua['entry'][0]['changes'][0]['value']['messages'][0]['id'] = 'wamid.UJIAN-PESAN-2';
        $this->kirimWebhook($kedua)->assertOk();

        $this->assertCount(1, $this->kirimWa, 'Cooldown 60 detik harus menahan pengiriman kedua.');
    }

    /** Pasang fake pengirim WhatsApp + paksa kanal OTP = whatsapp. */
    private function pasangPengirimWa(): void
    {
        config([
            'member.otp.channel' => 'whatsapp',
            'member.otp.fallback' => '',
            'member.otp.log_codes' => true,
        ]);

        $uji = $this;

        $this->app->instance(WhatsappOtpSender::class, new class($uji) implements WhatsappOtpSender
        {
            public function __construct(private object $uji) {}

            public function send(string $to, string $kode): void
            {
                $this->uji->catatWa($to, $kode);
            }
        });
    }

    public function catatWa(string $to, string $kode): void
    {
        $this->kirimWa[] = ['to' => $to, 'kode' => $kode];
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
