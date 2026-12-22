<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * End-to-end alur OTP WhatsApp (semua fake): pendaftaran -> Cloud API
 * benar-benar dipanggil (HTTP di-fake) -> kode ditangkap dari payload
 * template -> verifikasi benar -> auto-login + nomor terverifikasi.
 *
 * Membuktikan seluruh rantai L9 (adapter + OtpChannelManager + verifikasi)
 * terhubung tanpa mengirim pesan sungguhan.
 */
class OtpWhatsappE2eTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'member.otp.channel'          => 'whatsapp',
            'member.otp.fallback'         => '',
            'services.whatsapp.phone_number_id'   => 'PNID-E2E',
            'services.whatsapp.access_token'      => 'token-e2e',
            'services.whatsapp.template_auth'     => 'ibgrup_verification_code',
            'services.whatsapp.graph_url'         => 'https://graph.example.test',
            'services.whatsapp.graph_version'     => 'v27.0',
        ]);
    }

    public function test_pendaftaran_sampai_terverifikasi_lewat_whatsapp_cloud_api(): void
    {
        Http::fake([
            'graph.example.test/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages'          => [['id' => 'wamid.E2E']],
            ], 200),
        ]);

        // 1) Register - OTP dikirim lewat Cloud API (HTTP di-fake).
        $this->post('/register', [
            'nama'                 => 'Gerry Moeis',
            'phone'                => '+6281234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ])->assertRedirect('/verifikasi');

        $user = User::where('phone', '081234567890')->firstOrFail();
        $this->assertNull($user->phone_verified_at, 'Nomor belum terverifikasi.');

        // 2) Tangkap kode OTP dari payload template yang benar-benar terkirim.
        $kode = null;

        Http::assertSent(function ($request) use (&$kode): bool {
            if (! str_contains($request->url(), '/PNID-E2E/messages')) {
                return false;
            }

            $payload = $request->data();
            $kode = $payload['template']['components'][0]['parameters'][0]['text'];

            return $payload['to'] === '+6281234567890'
                && $payload['template']['name'] === 'ibgrup_verification_code';
        });

        $this->assertMatchesRegularExpression(
            '/^\d{6}$/',
            (string) $kode,
            'Payload template harus memuat kode OTP 6 digit.'
        );

        // 3) Verifikasi kode benar -> auto-login + nomor terverifikasi.
        $this->post('/verifikasi', ['kode' => $kode])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertNotNull($user->fresh()->phone_verified_at, 'Nomor harus terverifikasi.');
    }

    public function test_pengiriman_whatsapp_gagal_membatalkan_pendaftaran_secara_bersih(): void
    {
        Http::fake([
            'graph.example.test/*' => Http::response([], 401),
        ]);

        $this->post('/register', [
            'nama'                 => 'Gerry Moeis',
            'phone'                => '+6281234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ])->assertSessionHasErrors('phone');

        $this->assertDatabaseMissing('users', ['phone' => '081234567890']);
        $this->assertSame(0, User::count(), 'Akun tidak boleh tertinggal bila pengiriman OTP gagal.');
    }
}
