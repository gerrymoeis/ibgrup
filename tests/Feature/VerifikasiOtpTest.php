<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifikasiOtpTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, message: string}> */
    public array $kirimSms = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->kirimSms = [];

        $uji = $this;

        $this->app->instance(SmsSender::class, new class($uji) implements SmsSender
        {
            public function __construct(private object $uji) {}

            public function send(string $to, string $message): void
            {
                $this->uji->kirimSms[] = ['to' => $to, 'message' => $message];
            }
        });

        config([
            'member.otp.channel'  => 'sms',
            'member.otp.fallback' => '',
        ]);
    }

    public function test_halaman_verifikasi_ditampilkan_dengan_nomor_termask(): void
    {
        $this->daftar();
        $this->withoutVite();

        $response = $this->get('/verifikasi');

        $response->assertOk();
        $response->assertSee('0812*****890');
        $response->assertSee('name="kode"', false);
    }

    public function test_kode_dikirim_otomatis_hanya_sa_belum_ada_yang_aktif(): void
    {
        $this->daftar();

        $this->get('/verifikasi')->assertOk();
        $this->assertCount(1, $this->kirimSms);

        // Kunjungan ulang: kode aktif masih berlaku - TIDAK kirim lagi.
        $this->get('/verifikasi')->assertOk();
        $this->assertCount(1, $this->kirimSms);
    }

    public function test_tanpa_sesi_dan_tanpa_login_redirect_ke_register(): void
    {
        $this->get('/verifikasi')->assertRedirect('/register');
    }

    /** Bounce tanpa penjelasan = "error aneh" (keluhan user) - harus ada pesan ramah. */
    public function test_verifikasi_tanpa_sesi_mengarahkan_ke_register_dengan_penjelasan(): void
    {
        $this->withoutVite();

        $this->get('/verifikasi')->assertRedirect('/register');

        $this->get('/register')
            ->assertOk()
            ->assertSee('Sesi verifikasi tidak ditemukan', false);
    }

    public function test_tombol_verifikasi_wa_tampil_bila_nomor_bisnis_dikonfigurasi(): void
    {
        config(['services.whatsapp.business_number' => '628111222333']);
        $this->daftar();
        $this->withoutVite();

        $this->get('/verifikasi')
            ->assertOk()
            ->assertSee('https://wa.me/628111222333', false)
            ->assertSee('text=', false);
    }

    public function test_tombol_verifikasi_wa_tidak_tampil_tanpa_nomor_bisnis(): void
    {
        config(['services.whatsapp.business_number' => null]);
        $this->daftar();
        $this->withoutVite();

        $this->get('/verifikasi')->assertOk()->assertDontSee('wa.me');
    }

    public function test_kode_valid_mengaktifkan_nomor_lalu_login(): void
    {
        $user = $this->daftar();
        $this->get('/verifikasi')->assertOk();

        $response = $this->post('/verifikasi', ['kode' => $this->kodeTerkirim()]);

        $response->assertRedirect('/dashboard');
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('otp_pending_user_id'), 'Penanda alur OTP harus dihapus.');
    }

    public function test_kode_salah_ditolak_dan_pengguna_masih_tamu(): void
    {
        $user = $this->daftar();
        $this->get('/verifikasi')->assertOk();

        $response = $this->post('/verifikasi', ['kode' => $this->kodeSalah()]);

        $response->assertSessionHasErrors('kode');
        $this->assertNull($user->fresh()->phone_verified_at);
        $this->assertGuest();
    }

    public function test_kirim_ulang_mengikuti_cooldown(): void
    {
        $this->daftar();
        $this->get('/verifikasi')->assertOk();
        $this->assertCount(1, $this->kirimSms);

        // Terlalu cepat - ditolak cooldown service.
        $this->post('/verifikasi/kirim')->assertSessionHasErrors('phone');
        $this->assertCount(1, $this->kirimSms);

        $this->travel(61)->seconds();
        $this->post('/verifikasi/kirim')->assertSessionHasNoErrors();
        $this->assertCount(2, $this->kirimSms);
    }

    public function test_gerbang_mengarahkan_guest_ke_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_gerbang_mengarahkan_user_belum_terverifikasi_ke_verifikasi(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/verifikasi');
    }

    public function test_gerbang_mengizinkan_user_terverifikasi(): void
    {
        $user = User::factory()->create(['phone_verified_at' => now()]);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    private function daftar(): User
    {
        $this->post('/register', [
            'nama'                  => 'Gerry Moeis',
            'phone'                 => '+6281234567890',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'                => '1',
        ])->assertRedirect('/verifikasi');

        return User::where('phone', '081234567890')->firstOrFail();
    }

    private function kodeTerkirim(): string
    {
        $pesan = (string) end($this->kirimSms)['message'];

        preg_match('/\b(\d{6})\b/', $pesan, $cocok);

        return $cocok[1] ?? '';
    }

    private function kodeSalah(): string
    {
        return str_pad((string) (((int) $this->kodeTerkirim() + 1) % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
