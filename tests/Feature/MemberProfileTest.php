<?php

namespace Tests\Feature;

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberProfileTest extends TestCase
{
    use RefreshDatabase;

    private function userAktif(array $ubah = []): User
    {
        return User::factory()->create(array_merge([
            'nama'             => 'Gerry Moeis',
            'phone'            => '081234567890',
            'phone_verified_at' => now(),
        ], $ubah));
    }

    /** @return array<string, mixed> */
    private function dataProfil(array $ubah = []): array
    {
        return array_merge([
            'nama'   => 'Gerry Baru',
            'alamat' => 'Jl. Baru No. 2',
        ], $ubah);
    }

    public function test_tabel_users_tidak_memiliki_kolom_username(): void
    {
        $this->assertFalse(
            Schema::hasColumn('users', 'username'),
            'Login kini hanya no HP - kolom username sudah dihapus.'
        );
        $this->assertFalse(
            Schema::hasColumn('users', 'username_changed_at'),
            'Aturan ubah username 1x/30 hari (Q2) sudah tak berlaku.'
        );
    }

    public function test_update_nama_dan_alamat_valid(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil', $this->dataProfil())
            ->assertRedirect('/profil');

        $user->refresh();

        $this->assertSame('Gerry Baru', $user->nama);
        $this->assertSame('Jl. Baru No. 2', $user->profil->alamat);
    }

    /** Alamat wajib terenkripsi di database (golden rules). */
    public function test_alamat_tersimpan_terenkripsi(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)->patch('/profil', $this->dataProfil());

        $mentah = (string) DB::table('member_profiles')->where('user_id', $user->id)->value('alamat');

        $this->assertStringNotContainsString('Jl. Baru', $mentah);
    }

    public function test_nama_kosong_ditolak(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil', $this->dataProfil(['nama' => '']))
            ->assertSessionHasErrors('nama');

        $this->assertSame('Gerry Moeis', $user->fresh()->nama);
    }

    public function test_alamat_terlalu_panjang_ditolak(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil', $this->dataProfil(['alamat' => str_repeat('a', 501)]))
            ->assertSessionHasErrors('alamat');
    }

    public function test_username_tidak_ada_di_form_profil(): void
    {
        $this->withoutVite();

        $this->actingAs($this->userAktif())
            ->get('/profil')
            ->assertOk()
            ->assertDontSee('name="username"', false, 'Profil tak lagi punya field username.');
    }

    public function test_nomor_hp_tidak_bisa_diubah_lewat_form(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil', $this->dataProfil(['phone' => '089999999999']))
            ->assertSessionHasNoErrors();

        $this->assertSame('081234567890', $user->fresh()->phone, 'No HP hanya lewat alur verifikasi ulang.');
    }
}
