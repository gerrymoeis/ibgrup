<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VerificationCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_verification_codes_memiliki_kolom_otp(): void
    {
        $wajib = [
            'id',
            'user_id',
            'kanal',
            'tujuan',
            'kode_hash',
            'kedaluwarsa_pada',
            'dipakai_pada',
            'percobaan',
            'created_at',
            'kanal_pengiriman',
            'status_kirim',
            'gagal_alasan',
            'dikirim_pada',
        ];

        foreach ($wajib as $kolom) {
            $this->assertTrue(
                Schema::hasColumn('verification_codes', $kolom),
                "Kolom verification_codes.{$kolom} wajib ada."
            );
        }
    }

    /**
     * Nomor HP tujuan tidak boleh plaintext (golden rules KEAMANAN DATA).
     */
    public function test_tujuan_disimpan_terenkripsi(): void
    {
        $user = User::factory()->create();
        $nomor = '+6281234567801';

        VerificationCode::create([
            'user_id' => $user->id,
            'kanal' => 'phone',
            'tujuan' => $nomor,
            'kode_hash' => bcrypt('123456'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        $mentah = DB::table('verification_codes')->value('tujuan');

        $this->assertStringNotContainsString(
            '6281234567801',
            (string) $mentah,
            'Nomor tujuan OTP tidak boleh tersimpan plaintext.'
        );
    }

    public function test_kode_hash_bukan_plaintext(): void
    {
        $user = User::factory()->create();

        VerificationCode::create([
            'user_id' => $user->id,
            'kanal' => 'phone',
            'tujuan' => '+6281234567801',
            'kode_hash' => bcrypt('123456'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        $mentah = (string) DB::table('verification_codes')->value('kode_hash');

        $this->assertStringNotContainsString('123456', $mentah);
        $this->assertStringStartsWith('$2y$', $mentah);
    }

    public function test_nilai_bawaan_record_otp(): void
    {
        $user = User::factory()->create();

        $kode = VerificationCode::create([
            'user_id' => $user->id,
            'kanal' => 'phone',
            'tujuan' => '+6281234567801',
            'kode_hash' => bcrypt('654321'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        $this->assertSame(0, (int) $kode->percobaan);
        $this->assertNull($kode->dipakai_pada, 'Kode baru belum boleh terpakai.');
        $this->assertSame('phone', $kode->kanal);
    }

    public function test_kode_terkait_dengan_user(): void
    {
        $user = User::factory()->create();

        $kode = VerificationCode::create([
            'user_id' => $user->id,
            'kanal' => 'phone',
            'tujuan' => '+6281234567801',
            'kode_hash' => bcrypt('111222'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        $this->assertTrue($kode->user->is($user));
        $this->assertCount(1, $user->kodeVerifikasi);
    }
}
