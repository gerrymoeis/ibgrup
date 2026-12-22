<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function userAktif(array $ubah = []): User
    {
        return User::factory()->create(array_merge([
            'phone'            => '081234567890',
            'password'         => 'rahasia123',
            'phone_verified_at' => now(),
        ], $ubah));
    }

    /** @return array<string, string> */
    private function dataLogin(array $ubah = []): array
    {
        return array_merge([
            'phone'    => '081234567890',
            'password' => 'rahasia123',
        ], $ubah);
    }

    public function test_halaman_login_ditampilkan(): void
    {
        $this->withoutVite();

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('name="phone"', false);
        $response->assertDontSee('name="identifier"', false, 'Login kini hanya no HP + password.');
        $response->assertSee('name="password"', false);
    }

    public function test_login_dengan_nomor_hp(): void
    {
        $user = $this->userAktif();

        $this->post('/login', $this->dataLogin())->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_dengan_nomor_hp_format_internasional(): void
    {
        $user = $this->userAktif();

        $this->post('/login', $this->dataLogin([
            'phone' => '+6281234567890',
        ]))->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_nomor_hp_dinormalisasi_sebelum_dicari(): void
    {
        $user = $this->userAktif();

        $this->post('/login', $this->dataLogin([
            'phone' => ' 0812-3456-7890 ',
        ]))->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_nomor_hp_format_salah_ditolak_dengan_pesan_jelas(): void
    {
        $this->userAktif();

        $response = $this->post('/login', $this->dataLogin(['phone' => '12345']));

        $response->assertSessionHasErrors('phone');
        $this->assertStringContainsString(
            'format',
            strtolower((string) session('errors')->first('phone'))
        );
        $this->assertGuest();
    }

    public function test_password_salah_ditolak_dengan_pesan_generik(): void
    {
        $this->userAktif();

        $response = $this->post('/login', $this->dataLogin(['password' => 'salah123']));

        $response->assertSessionHasErrors('phone');
        $this->assertSame(
            'Nomor HP atau password salah.',
            session('errors')->first('phone')
        );
        $this->assertGuest();
    }

    public function test_nomor_hp_tidak_dikenal_ditolak_dengan_pesan_yang_sama(): void
    {
        $this->userAktif();

        $response = $this->post('/login', $this->dataLogin(['phone' => '0899999999999']));

        $response->assertSessionHasErrors('phone');
        $this->assertSame(
            'Nomor HP atau password salah.',
            session('errors')->first('phone'),
            'Pesan harus identik agar keberadaan akun tidak bisa ditebak.'
        );
    }

    public function test_rate_limit_5_percobaan_gagal_per_nomor_dan_ip(): void
    {
        $this->userAktif();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $this->dataLogin(['password' => "salah{$i}"]))
                ->assertSessionHasErrors('phone');
        }

        $response = $this->post('/login', $this->dataLogin());

        $response->assertSessionHasErrors('phone');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan',
            (string) session('errors')->first('phone')
        );
        $this->assertGuest();
    }

    public function test_akun_tidak_aktif_ditolak(): void
    {
        $this->userAktif(['is_active' => false]);

        $response = $this->post('/login', $this->dataLogin());

        $response->assertSessionHasErrors('phone');
        $this->assertStringContainsString(
            'tidak aktif',
            (string) session('errors')->first('phone')
        );
        $this->assertGuest();
    }

    public function test_sesi_diregenerasi_setelah_login(): void
    {
        $this->userAktif();
        $this->get('/login');

        $tokenSebelum = session()->token();

        $this->post('/login', $this->dataLogin())->assertRedirect('/dashboard');

        $this->assertNotSame(
            $tokenSebelum,
            session()->token(),
            'Token sesi harus berganti setelah login (anti session fixation).'
        );
    }

    public function test_login_mencatat_waktu_ip_dan_audit(): void
    {
        $user = $this->userAktif();

        $this->post('/login', $this->dataLogin());

        $user->refresh();

        $this->assertNotNull($user->last_login_at);
        $this->assertSame('127.0.0.1', $user->last_login_ip);
        $this->assertContains(
            'login',
            MemberActivity::where('user_id', $user->id)->pluck('aksi')->all()
        );
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = $this->userAktif();
        $this->post('/login', $this->dataLogin());
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_halaman_login_redirect_ke_dashboard_bila_sudah_login(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)->get('/login')->assertRedirect('/dashboard');
    }
}
