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
            'username'         => 'gerry',
            'phone'            => '081234567890',
            'password'         => 'rahasia123',
            'phone_verified_at' => now(),
        ], $ubah));
    }

    /** @return array<string, string> */
    private function dataLogin(array $ubah = []): array
    {
        return array_merge([
            'identifier' => 'gerry',
            'password'   => 'rahasia123',
        ], $ubah);
    }

    public function test_halaman_login_ditampilkan(): void
    {
        $this->withoutVite();

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('name="identifier"', false);
        $response->assertSee('name="password"', false);
    }

    public function test_login_dengan_username(): void
    {
        $user = $this->userAktif();

        $this->post('/login', $this->dataLogin())->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_dengan_nomor_hp_format_internasional(): void
    {
        $user = $this->userAktif();

        $this->post('/login', $this->dataLogin([
            'identifier' => '+6281234567890',
        ]))->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_identifier_username_tidak_sensitif_huruf(): void
    {
        $user = $this->userAktif();

        $this->post('/login', $this->dataLogin([
            'identifier' => '  Gerry  ',
        ]))->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_password_salah_ditolak_dengan_pesan_generik(): void
    {
        $this->userAktif();

        $response = $this->post('/login', $this->dataLogin(['password' => 'salah123']));

        $response->assertSessionHasErrors('identifier');
        $this->assertSame(
            'Identifier atau password salah.',
            session('errors')->first('identifier')
        );
        $this->assertGuest();
    }

    public function test_identifier_tidak_dikenal_ditolak_dengan_pesan_yang_sama(): void
    {
        $this->userAktif();

        $response = $this->post('/login', $this->dataLogin(['identifier' => 'tidakada']));

        $response->assertSessionHasErrors('identifier');
        $this->assertSame(
            'Identifier atau password salah.',
            session('errors')->first('identifier'),
            'Pesan harus identik agar keberadaan akun tidak bisa ditebak.'
        );
    }

    public function test_rate_limit_5_percobaan_gagal_per_identifier_dan_ip(): void
    {
        $this->userAktif();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $this->dataLogin(['password' => "salah{$i}"]))
                ->assertSessionHasErrors('identifier');
        }

        $response = $this->post('/login', $this->dataLogin());

        $response->assertSessionHasErrors('identifier');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan',
            (string) session('errors')->first('identifier')
        );
        $this->assertGuest();
    }

    public function test_akun_tidak_aktif_ditolak(): void
    {
        $this->userAktif(['is_active' => false]);

        $response = $this->post('/login', $this->dataLogin());

        $response->assertSessionHasErrors('identifier');
        $this->assertStringContainsString(
            'tidak aktif',
            (string) session('errors')->first('identifier')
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
