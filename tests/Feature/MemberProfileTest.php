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

    public function test_tabel_member_profiles_memiliki_kolom_yang_direncanakan(): void
    {
        foreach (['id', 'user_id', 'alamat', 'created_at', 'updated_at'] as $kolom) {
            $this->assertTrue(
                Schema::hasColumn('member_profiles', $kolom),
                "Kolom member_profiles.{$kolom} wajib ada."
            );
        }
    }

    /**
     * Enkripsi diterapkan sedini & seproper mungkin (golden rules KEAMANAN DATA).
     */
    public function test_alamat_disimpan_terenkripsi_bukan_plaintext(): void
    {
        $user = User::factory()->create();
        $alamat = 'Jl. Merdeka No. 123, Bandung';

        MemberProfile::create(['user_id' => $user->id, 'alamat' => $alamat]);

        $mentah = DB::table('member_profiles')
            ->where('user_id', $user->id)
            ->value('alamat');

        $this->assertIsString($mentah);
        $this->assertStringNotContainsString(
            'Jl. Merdeka',
            (string) $mentah,
            'Alamat tidak boleh tersimpan plaintext di database.'
        );
    }

    public function test_alamat_terbaca_kembali_sesuai_setelah_diacak(): void
    {
        $user = User::factory()->create();
        $alamat = 'Jl. Merdeka No. 123, Bandung';

        $dibuat = MemberProfile::create(['user_id' => $user->id, 'alamat' => $alamat]);

        $this->assertSame($alamat, $dibuat->fresh()->alamat);
        $this->assertSame($alamat, $user->profil->alamat);
    }

    public function test_satu_user_hanya_memiliki_satu_profil(): void
    {
        $user = User::factory()->create();

        MemberProfile::create(['user_id' => $user->id, 'alamat' => 'Alamat pertama']);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        MemberProfile::create(['user_id' => $user->id, 'alamat' => 'Alamat kedua']);
    }

    public function test_profil_tanpa_alamat_diperbolehkan(): void
    {
        $user = User::factory()->create();

        $profil = MemberProfile::create(['user_id' => $user->id]);

        $this->assertNull($profil->alamat);
    }
}
