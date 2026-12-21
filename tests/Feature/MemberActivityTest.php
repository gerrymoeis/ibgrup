<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_member_activities_memiliki_kolom_audit(): void
    {
        foreach (['id', 'user_id', 'aksi', 'meta', 'ip', 'created_at', 'updated_at'] as $kolom) {
            $this->assertTrue(
                Schema::hasColumn('member_activities', $kolom),
                "Kolom member_activities.{$kolom} wajib ada."
            );
        }
    }

    /**
     * meta bisa memuat data sensitif - wajib terenkripsi.
     */
    public function test_meta_disimpan_terenkripsi(): void
    {
        $user = User::factory()->create();

        MemberActivity::create([
            'user_id' => $user->id,
            'aksi' => 'login',
            'meta' => ['ip_lama' => '10.0.0.1'],
            'ip' => '10.0.0.2',
        ]);

        $mentah = (string) DB::table('member_activities')->value('meta');

        $this->assertStringNotContainsString('10.0.0.1', $mentah, 'meta tidak boleh plaintext.');
    }

    public function test_meta_terbaca_kembali_sesuai(): void
    {
        $user = User::factory()->create();

        $aktivitas = MemberActivity::create([
            'user_id' => $user->id,
            'aksi' => 'login',
            'meta' => ['ip_lama' => '10.0.0.1'],
            'ip' => '10.0.0.2',
        ]);

        $this->assertSame(['ip_lama' => '10.0.0.1'], $aktivitas->fresh()->meta);
    }

    public function test_aktivitas_terkait_dengan_user(): void
    {
        $user = User::factory()->create();

        MemberActivity::create([
            'user_id' => $user->id,
            'aksi' => 'register',
            'ip' => '10.0.0.3',
        ]);

        $this->assertCount(1, $user->aktivitas);
        $this->assertSame('register', $user->aktivitas->first()->aksi);
    }
}
