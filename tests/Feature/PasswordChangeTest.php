<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private function userAktif(): User
    {
        return User::factory()->create([
            'username'         => 'gerry',
            'phone'            => '081234567890',
            'password'         => 'rahasia123',
            'phone_verified_at' => now(),
        ]);
    }

    /** @return array<string, string> */
    private function dataGanti(array $ubah = []): array
    {
        return array_merge([
            'password_lama'         => 'rahasia123',
            'password'              => 'barupass123',
            'password_confirmation' => 'barupass123',
        ], $ubah);
    }

    public function test_ganti_password_sukses(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil/password', $this->dataGanti())
            ->assertRedirect('/profil');

        $user->refresh();

        $this->assertTrue(Hash::check('barupass123', $user->password));
        $this->assertNotNull($user->password_changed_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_lama_wajib_dan_harus_benar(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil/password', $this->dataGanti(['password_lama' => 'salah123']))
            ->assertSessionHasErrors('password_lama');

        $this->assertTrue(
            Hash::check('rahasia123', $user->fresh()->password),
            'Password tidak boleh berubah bila konfirmasi lama salah.'
        );
    }

    public function test_password_baru_harus_berbeda_dari_lama(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil/password', $this->dataGanti([
                'password'              => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ]))
            ->assertSessionHasErrors('password');
    }

    public function test_password_baru_harus_huruf_angka_dan_cukup_panjang(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)
            ->patch('/profil/password', $this->dataGanti([
                'password'              => 'abcdefghij',
                'password_confirmation' => 'abcdefghij',
            ]))
            ->assertSessionHasErrors('password');

        $this->actingAs($user)
            ->patch('/profil/password', $this->dataGanti([
                'password'              => 'ab1',
                'password_confirmation' => 'ab1',
            ]))
            ->assertSessionHasErrors('password');
    }

    /** Semua sesi lain (browser berbeda) harus mati setelah ganti password. */
    public function test_sesi_lain_diputus(): void
    {
        $user = $this->userAktif();

        DB::table('sessions')->insert([
            'id'            => 'sesi-browser-lain',
            'user_id'       => $user->id,
            'ip_address'    => '10.0.0.9',
            'user_agent'    => 'perangkat-lain',
            'payload'       => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);

        $this->actingAs($user)->patch('/profil/password', $this->dataGanti());

        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-browser-lain']);
    }

    public function test_ganti_password_dicatat_di_audit(): void
    {
        $user = $this->userAktif();

        $this->actingAs($user)->patch('/profil/password', $this->dataGanti());

        $this->assertContains(
            'ganti_password',
            MemberActivity::where('user_id', $user->id)->pluck('aksi')->all()
        );
    }
}
