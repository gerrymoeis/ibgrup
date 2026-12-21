<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\MemberActivity;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\PhoneVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class PhoneVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, message: string}> */
    public array $kirimSms = [];

    public bool $pengirimGagal = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kirimSms = [];
        $this->pengirimGagal = false;

        $uji = $this;

        $this->app->instance(SmsSender::class, new class($uji) implements SmsSender
        {
            public function __construct(private object $uji) {}

            public function send(string $to, string $message): void
            {
                if ($this->uji->pengirimGagal) {
                    throw new RuntimeException('Provider sedang gangguan.');
                }

                $this->uji->kirimSms[] = ['to' => $to, 'message' => $message];
            }
        });

        config([
            'member.otp.channel'  => 'sms',
            'member.otp.fallback' => '',
        ]);
    }

    public function test_kirim_membuat_kode_dan_mengirimkannya_ke_penerima(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);

        $record = $this->service()->kirim($user);

        $this->assertCount(1, $this->kirimSms);
        $this->assertSame('081234567890', $this->kirimSms[0]['to']);
        $this->assertSame('sms', $record->kanal_pengiriman);
        $this->assertSame('terkirim', $record->status_kirim);
        $this->assertNotNull($record->dikirim_pada);
        $this->assertSame('phone', $record->kanal);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->kodeTerkirim());
    }

    /** Kode OTP tidak boleh pernah tersimpan plaintext (golden rules). */
    public function test_kode_tidak_pernah_tersimpan_plaintext(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);

        $this->service()->kirim($user);

        $kode = $this->kodeTerkirim();
        $mentah = (string) DB::table('verification_codes')->value('kode_hash');

        $this->assertStringNotContainsString($kode, $mentah);
        $this->assertStringStartsWith('$2y$', $mentah);
    }

    public function test_kode_lama_dimatikan_saat_kirim_baru(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $kodePertama = $this->kodeTerkirim();

        $this->travel(61)->seconds();
        $service->kirim($user);
        $kodeKedua = $this->kodeTerkirim();

        $this->assertNotSame($kodePertama, $kodeKedua);

        $this->assertFalse($service->verifikasi($user, $kodePertama), 'Kode lama tidak boleh berlaku lagi.');
        $this->assertTrue($service->verifikasi($user, $kodeKedua));
    }

    public function test_permintaan_terlalu_cepat_ditolak_cooldown(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);

        try {
            $service->kirim($user);
            $this->fail('Seharusnya ditolak karena cooldown.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Tunggu', $e->errors()['phone'][0]);
        }
    }

    public function test_batas_permintaan_per_jam(): void
    {
        config(['member.otp.max_per_hour' => 1]);
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $this->travel(61)->seconds();

        try {
            $service->kirim($user);
            $this->fail('Seharusnya ditolak oleh batas per jam.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('1 jam', $e->errors()['phone'][0]);
        }
    }

    public function test_batas_permintaan_per_hari(): void
    {
        config(['member.otp.max_per_hour' => 99, 'member.otp.max_per_day' => 1]);
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $this->travel(61)->seconds();

        try {
            $service->kirim($user);
            $this->fail('Seharusnya ditolak oleh batas harian.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('besok', $e->errors()['phone'][0]);
        }
    }

    public function test_verifikasi_berhasil_menandai_nomor_terverifikasi(): void
    {
        $user = User::factory()->unverifiedPhone()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $kode = $this->kodeTerkirim();

        $this->assertTrue($service->verifikasi($user, $kode));
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertNotNull(
            VerificationCode::where('user_id', $user->id)->first()->dipakai_pada,
            'Kode harus ditandai terpakai.'
        );
    }

    public function test_kode_salah_menghitung_percobaan(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $kode = $this->kodeTerkirim();
        $salah = $this->kodeSalahDari($kode);

        $this->assertFalse($service->verifikasi($user, $salah));

        $record = VerificationCode::where('user_id', $user->id)->first();
        $this->assertSame(1, (int) $record->percobaan);
        $this->assertNull($record->dipakai_pada, 'Percobaan salah tidak boleh memakai kode.');

        // Kode asli masih berlaku selama belum mencapai batas percobaan.
        $this->assertTrue($service->verifikasi($user, $kode));
    }

    public function test_verifikasi_ditolak_setelah_mencapai_batas_percobaan(): void
    {
        config(['member.verification.phone_otp_max_attempts' => 2]);
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $kode = $this->kodeTerkirim();
        $salah = $this->kodeSalahDari($kode);

        $service->verifikasi($user, $salah);
        $service->verifikasi($user, $salah);

        $this->assertFalse(
            $service->verifikasi($user, $kode),
            'Kode asli harus ditolak setelah batas percobaan tercapai.'
        );
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_verifikasi_ditolak_ketika_kode_kedaluwarsa(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);

        $record = VerificationCode::create([
            'user_id'          => $user->id,
            'kanal'            => 'phone',
            'tujuan'           => '+6281234567890',
            'kode_hash'        => bcrypt('123456'),
            'kedaluwarsa_pada' => now()->subMinute(),
        ]);

        $this->assertFalse($this->service()->verifikasi($user, '123456'));
        $this->assertNull($record->fresh()->dipakai_pada);
    }

    public function test_kode_hanya_bisa_dipakai_satu_kali(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $kode = $this->kodeTerkirim();

        $this->assertTrue($service->verifikasi($user, $kode));
        $this->assertFalse($service->verifikasi($user, $kode), 'Kode bekas tidak boleh dipakai ulang.');
    }

    public function test_pengiriman_gagal_memberi_pesan_ramah_dan_record_gagal(): void
    {
        $this->pengirimGagal = true;
        $user = User::factory()->create(['phone' => '+6281234567890']);

        try {
            $this->service()->kirim($user);
            $this->fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('belum bisa dikirim', $e->errors()['phone'][0]);
        }

        $record = VerificationCode::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('gagal', $record->status_kirim);
        $this->assertNotNull($record->dipakai_pada, 'Kode gagal kirim harus langsung dimatikan.');
        $this->assertStringContainsString('gangguan', (string) $record->gagal_alasan);
    }

    public function test_nomor_tidak_valid_ditolak_sebelum_kirim(): void
    {
        $user = User::factory()->create(['phone' => '12345']);

        try {
            $this->service()->kirim($user);
            $this->fail('Seharusnya menolak nomor tidak valid.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('tidak valid', $e->errors()['phone'][0]);
        }

        $this->assertCount(0, $this->kirimSms);
    }

    public function test_aktivitas_dicatat_untuk_pengiriman_dan_verifikasi(): void
    {
        $user = User::factory()->create(['phone' => '+6281234567890']);
        $service = $this->service();

        $service->kirim($user);
        $service->verifikasi($user, $this->kodeTerkirim());

        $aksi = MemberActivity::where('user_id', $user->id)->pluck('aksi')->all();

        $this->assertContains('otp_dikirim', $aksi);
        $this->assertContains('verifikasi_telepon', $aksi);
    }

    private function service(): PhoneVerificationService
    {
        return app(PhoneVerificationService::class);
    }

    /** Ambil kode terakhir yang benar-benar dikirim (dari pesan SMS log). */
    private function kodeTerkirim(): string
    {
        $pesan = (string) end($this->kirimSms)['message'];

        preg_match('/\b(\d{6})\b/', $pesan, $cocok);

        return $cocok[1] ?? '';
    }

    /** Kode pasti berbeda dari kode asli (untuk menguji percobaan salah). */
    private function kodeSalahDari(string $kode): string
    {
        return str_pad((string) (((int) $kode + 1) % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
