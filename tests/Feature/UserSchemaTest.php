<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserSchemaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Kolom wajib users sesuai skema Fase 1 (doc dev_notes/03 §4.1).
     */
    public function test_tabel_users_memiliki_seluruh_kolom_fase_satu(): void
    {
        $wajib = [
            'id',
            'nama',
            'username',
            'phone',
            'password',
            'peran',
            'is_active',
            'phone_verified_at',
            'password_changed_at',
            'last_login_at',
            'last_login_ip',
            'remember_token',
            'created_at',
            'updated_at',
        ];

        foreach ($wajib as $kolom) {
            $this->assertTrue(
                Schema::hasColumn('users', $kolom),
                "Kolom users.{$kolom} wajib ada (skema Fase 1)."
            );
        }
    }

    /**
     * Fase 1 tanpa verifikasi email (arahan user 21 Des 2026).
     */
    public function test_tabel_users_tidak_memiliki_kolom_email(): void
    {
        $this->assertFalse(
            Schema::hasColumn('users', 'email'),
            'Fase 1 tidak memakai email - kolom email tidak boleh ada.'
        );

        $this->assertFalse(
            Schema::hasColumn('users', 'email_verified_at'),
            'Fase 1 tidak memakai verifikasi email.'
        );
    }

    /**
     * Username & nomor HP unik - mencegah duplikasi akun (prioritas 1: validitas data).
     */
    public function test_username_dan_phone_bersifat_unik(): void
    {
        User::factory()->create([
            'username' => 'gerry',
            'phone' => '+6281234567801',
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create([
            'username' => 'gerry',
            'phone' => '+6281234567802',
        ]);
    }

    /**
     * Password selalu di-hash - tidak pernah tersimpan plaintext.
     */
    public function test_password_disimpan_terhash(): void
    {
        $user = User::factory()->create(['password' => 'rahasia123']);

        $this->assertNotSame('rahasia123', $user->password);
        $this->assertStringStartsWith('$2y$', $user->password);
    }

    /**
     * Nilai bawaan: peran member & akun aktif (tanpa input dari form).
     */
    public function test_nilai_bawaan_peran_member_dan_akun_aktif(): void
    {
        $user = User::factory()->create();

        $this->assertSame('member', $user->peran);
        $this->assertTrue((bool) $user->is_active);
        $this->assertNull($user->phone_verified_at, 'Nomor HP harus belum terverifikasi saat dibuat.');
    }

    /**
     * Reset password memakai identifier (username/no HP) - bukan email.
     */
    public function test_tabel_token_reset_memakai_identifier_bukan_email(): void
    {
        $this->assertTrue(Schema::hasColumn('password_reset_tokens', 'identifier'));
        $this->assertFalse(Schema::hasColumn('password_reset_tokens', 'email'));
    }
}
