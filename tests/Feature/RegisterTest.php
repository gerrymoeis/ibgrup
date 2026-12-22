<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\MemberActivity;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $ubah */
    private function dataValid(array $ubah = []): array
    {
        return array_merge([
            'nama'                 => 'Gerry Moeis',
            'username'             => 'gerry',
            'phone'                => '+6281234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ], $ubah);
    }

    public function test_halaman_register_ditampilkan(): void
    {
        $this->withoutVite();

        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('name="nama"', false);
        $response->assertSee('name="username"', false);
        $response->assertSee('name="phone"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('name="setuju"', false);
    }

    public function test_register_valid_membuat_akun_belum_terverifikasi_dan_redirect_ke_otp(): void
    {
        $response = $this->post('/register', $this->dataValid());

        $response->assertRedirect('/verifikasi');

        $user = User::where('username', 'gerry')->firstOrFail();

        $this->assertNull($user->phone_verified_at, 'Nomor HP harus belum terverifikasi.');
        $this->assertSame('member', $user->peran);
        $this->assertTrue($user->is_active);
        $this->assertNotSame('rahasia123', $user->password);
        $this->assertGuest();
        $this->assertSame($user->id, session('otp_pending_user_id'));
    }

    public function test_nomor_hp_dinormalisasi_sebelum_disimpan(): void
    {
        $this->post('/register', $this->dataValid([
            'username' => 'gerry',
            'phone'    => '62812-3456-7890',
        ]));

        $this->assertSame('081234567890', User::where('username', 'gerry')->firstOrFail()->phone);
    }

    /**
     * Pendaftaran hanya SAH bila kode OTP berhasil dikirim. Bila pengiriman
     * gagal, tidak boleh ada akun "setengah jadi" yang tertinggal di
     * database (prioritas 1: validitas & kelengkapan data).
     */
    public function test_pengiriman_otp_gagal_membatalkan_pendaftaran_secara_bersih(): void
    {
        config(['member.otp.channel' => 'sms', 'member.otp.fallback' => '']);

        $this->app->instance(SmsSender::class, new class implements SmsSender
        {
            public function send(string $to, string $message): void
            {
                throw new RuntimeException('kanal pengiriman sedang down');
            }
        });

        $response = $this->post('/register', $this->dataValid());

        $response->assertRedirect();
        $response->assertSessionHasErrors('phone');
        $this->assertSame(0, User::count(), 'Akun tidak boleh tersisa bila kode OTP gagal dikirim.');
        $this->assertSame(0, VerificationCode::count(), 'Kode OTP tidak boleh tertinggal.');
        $this->assertNull(session('otp_pending_user_id'));
        $this->assertGuest();
    }

    public function test_pendaftaran_sukses_membuat_kode_otp_aktif(): void
    {
        $response = $this->post('/register', $this->dataValid());

        $response->assertRedirect('/verifikasi');

        $user = User::where('phone', '081234567890')->firstOrFail();
        $kode = VerificationCode::where('user_id', $user->id)->firstOrFail();

        $this->assertSame('phone', $kode->kanal);
        $this->assertSame('081234567890', $kode->tujuan);
        $this->assertNull($kode->dipakai_pada, 'Kode masih aktif (belum dipakai).');
        $this->assertTrue($kode->kedaluwarsa_pada->isFuture());
    }

    public function test_username_dinormalisasi_lowercase(): void
    {
        $this->post('/register', $this->dataValid([
            'username' => '  Gerry_1  ',
        ]));

        $this->assertSame('gerry_1', User::where('username', 'gerry_1')->firstOrFail()->username);
    }

    public function test_field_wajib_kosong_ditolak(): void
    {
        $response = $this->post('/register', []);

        $response->assertSessionHasErrors(['nama', 'username', 'phone', 'password', 'setuju']);
        $this->assertSame(0, User::count());
    }

    public function test_username_harus_lowercase_alnum_underscore_dan_diawali_huruf(): void
    {
        $response = $this->post('/register', $this->dataValid(['username' => '123gerry']));

        $response->assertSessionHasErrors('username');
        $this->assertSame(0, User::count());
    }

    public function test_password_wajib_memiliki_huruf_dan_angka(): void
    {
        $response = $this->post('/register', $this->dataValid([
            'password'             => 'abcdefghij',
            'password_confirmation' => 'abcdefghij',
        ]));

        $response->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_password_pendek_ditolak(): void
    {
        $response = $this->post('/register', $this->dataValid([
            'password'             => 'ab1',
            'password_confirmation' => 'ab1',
        ]));

        $response->assertSessionHasErrors('password');
    }

    public function test_username_sudah_terdaftar_ditolak(): void
    {
        User::factory()->create(['username' => 'gerry', 'phone' => '+6289999999991']);

        $response = $this->post('/register', $this->dataValid());

        $response->assertSessionHasErrors('username');
        $this->assertSame(1, User::count());
    }

    public function test_nomor_hp_sudah_terdaftar_ditolak(): void
    {
        User::factory()->create(['username' => 'lain', 'phone' => '081234567890']);

        $response = $this->post('/register', $this->dataValid(['username' => 'gerry']));

        $response->assertSessionHasErrors('phone');
        $this->assertSame(1, User::count());
    }

    public function test_checkbox_setuju_wajib_dicentang(): void
    {
        $response = $this->post('/register', $this->dataValid(['setuju' => null]));

        $response->assertSessionHasErrors('setuju');
        $this->assertSame(0, User::count());
    }

    /**
     * Race condition: baris pesaing masuk DI ANTARA validasi & insert.
     * Harus tertangkap sebagai pesan ramah - bukan error 500.
     */
    public function test_race_unique_ditolak_dengan_pesan_ramah(): void
    {
        $sudah = false;

        User::creating(function () use (&$sudah) {
            if ($sudah) {
                return;
            }

            $sudah = true;
            User::factory()->create(['username' => 'gerry', 'phone' => '+6289999999999']);
        });

        $response = $this->post('/register', $this->dataValid());

        $response->assertSessionHasErrors('username');
        $this->assertSame(1, User::count(), 'Hanya baris pesaing yang tersimpan - pendaftaran gagal.');
    }

    public function test_pendaftaran_dibatasi_5_kali_per_menit_per_ip(): void
    {
        $statusTerakhir = 200;

        for ($i = 0; $i < 6; $i++) {
            $statusTerakhir = $this->post('/register', $this->dataValid())->status();
        }

        $this->assertSame(429, $statusTerakhir, 'Pendaftaran ke-6 harus ditolak throttle.');
    }

    public function test_pendaftaran_dicatat_di_audit_log(): void
    {
        $this->post('/register', $this->dataValid());

        $user = User::where('username', 'gerry')->firstOrFail();

        $this->assertSame(
            ['register', 'otp_dikirim'],
            MemberActivity::where('user_id', $user->id)->orderBy('id')->pluck('aksi')->all()
        );
    }
}
