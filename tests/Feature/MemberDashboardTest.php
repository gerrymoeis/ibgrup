<?php

namespace Tests\Feature;

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function userAktif(array $ubah = []): User
    {
        return User::factory()->create(array_merge([
            'nama'             => 'Gerry Moeis',
            'username'         => 'gerry',
            'phone'            => '081234567890',
            'phone_verified_at' => now(),
        ], $ubah));
    }

    public function test_dashboard_menampilkan_info_member(): void
    {
        $this->actingAs($this->userAktif());
        $this->withoutVite();

        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Gerry Moeis');
        $response->assertSee('gerry');
        $response->assertSee('Keluar');
    }

    public function test_profil_menampilkan_data_dan_alamat(): void
    {
        $user = $this->userAktif();
        MemberProfile::create(['user_id' => $user->id, 'alamat' => 'Jl. Merdeka No. 1']);
        $this->actingAs($user);
        $this->withoutVite();

        $response = $this->get('/profil');

        $response->assertOk();
        $response->assertSee('Gerry Moeis');
        $response->assertSee('Jl. Merdeka No. 1');
        $response->assertSee('081234567890');
        // Nomor HP tampil sebagai teks - TIDAK ada input yang bisa mengubahnya.
        $response->assertDontSee('name="phone"', false);
    }

    public function test_user_belum_terverifikasi_ditolak_gerbang(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/verifikasi');
        $this->actingAs($user)->get('/profil')->assertRedirect('/verifikasi');
    }
}
