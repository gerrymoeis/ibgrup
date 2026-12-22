<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordResetOtpTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{to: string, message: string}> */
    public array $kirimSms = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->kirimSms = [];

        $uji = $this;

        $this->app->instance(SmsSender::class, new class($uji) implements SmsSender
        {
            public function __construct(private object $uji) {}

            public function send(string $to, string $message): void
            {
                $this->uji->kirimSms[] = ['to' => $to, 'message' => $message];
            }
        });

        config([
            'member.otp.channel'  => 'sms',
            'member.otp.fallback' => '',
        ]);
    }

    private function userAktif(array $ubah = []): User
    {
        return User::factory()->create(array_merge([
            'phone'            => '081234567890',
            'password'         => 'rahasia123',
            'phone_verified_at' => now(),
        ], $ubah));
    }

    public function test_halaman_lupa_password_ditampilkan(): void
    {
        $this->withoutVite();

        $response = $this->get('/lupa-password');

        $response->assertOk();
        $response->assertSee('name="phone"', false);
        $response->assertDontSee('name="identifier"', false, 'Pemulihan kini hanya via no HP.');
    }

    public function test_alur_lengkap_reset_password(): void
    {
        $user = $this->userAktif();
        $this->withoutVite();

        // 1. Minta kode
        $this->post('/lupa-password', ['phone' => '081234567890'])
            ->assertRedirect('/lupa-password/kode');
        $this->assertCount(1, $this->kirimSms);

        // 2. Halaman kode
        $this->get('/lupa-password/kode')->assertOk();

        // 3. Masukkan kode
        $this->post('/lupa-password/kode', ['kode' => $this->kodeTerkirim()])
            ->assertRedirect('/lupa-password/reset');
        $this->get('/lupa-password/reset')->assertOk();

        // 4. Simpan password baru
        $this->post('/lupa-password/reset', [
            'password'              => 'barupass123',
            'password_confirmation' => 'barupass123',
        ])->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertTrue(Hash::check('barupass123', $user->password));
        $this->assertNotNull($user->password_changed_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_nomor_hp_tidak_dikenal_mendapat_pesan_generik(): void
    {
        $this->userAktif();

        // Kasus tidak dikenal (format valid, nomor tak terdaftar)
        $this->post('/lupa-password', ['phone' => '0899999999999'])
            ->assertRedirect('/lupa-password/kode')
            ->assertSessionHasNoErrors();
        $pesanTidakDikenal = session('sukses');
        $this->assertCount(0, $this->kirimSms, 'Kode tidak boleh dikirim ke nomor tak dikenal.');
        $this->assertNull(session('recovery_pending_user_id'));

        // Kasus terdaftar - pesan harus SAMA (anti enumerasi)
        $this->post('/lupa-password', ['phone' => '081234567890'])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $pesanTidakDikenal,
            session('sukses'),
            'Pesan harus identik agar keberadaan akun tidak bisa ditebak.'
        );
        $this->assertCount(1, $this->kirimSms);
    }

    /**
     * Nomor BELUM terverifikasi tetap menerima kode reset.
     *
     * Alasan: bila diblokir, anggota yang daftar tapi belum verifikasi lalu
     * lupa password akan TERKUNCI PERMANEN - nomor sudah dipakai (tak bisa
     * daftar ulang) dan ia tak bisa login untuk menyelesaikan verifikasi.
     * Blokiran juga membocorkan status akun (anti-enumerasi). Risiko nol:
     * penyerang tetap harus menerima SMS di nomor tersebut.
     */
    public function test_nomor_belum_terverifikasi_tetap_bisa_menerima_kode(): void
    {
        $user = $this->userAktif(['phone_verified_at' => null]);

        $this->post('/lupa-password', ['phone' => '081234567890'])
            ->assertRedirect('/lupa-password/kode')
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $this->kirimSms);
        $this->assertSame($user->id, session('recovery_pending_user_id'));

        // Gerbang verifikasi TETAP berlaku setelah login - status tidak
        // berubah hanya karena pemulihan password.
        $this->post('/lupa-password/kode', ['kode' => $this->kodeTerkirim()])
            ->assertRedirect('/lupa-password/reset');

        $this->post('/lupa-password/reset', [
            'password'              => 'barupass123',
            'password_confirmation' => 'barupass123',
        ])->assertRedirect('/dashboard');

        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_akun_tidak_aktif_tidak_mengirim_kode(): void
    {
        $this->userAktif(['is_active' => false]);

        $this->post('/lupa-password', ['phone' => '081234567890'])
            ->assertSessionHasNoErrors();

        $this->assertCount(0, $this->kirimSms);
        $this->assertNull(session('recovery_pending_user_id'));
    }

    /**
     * Anti-enumerasi END-TO-END: nomor tak dikenal harus diperlakukan sama
     * persis dengan nomor terdaftar - halaman kode tetap tampil dan pesan
     * "kode salah" identik, sehingga keberadaan akun tak bisa ditebak.
     */
    public function test_nomor_tak_dikenal_diperlakukan_sama_persis_dengan_terdaftar(): void
    {
        $this->userAktif();

        // 1) Nomor tak dikenal: halaman kode tampil (tanpa bounce senyap)
        $this->post('/lupa-password', ['phone' => '0899999999999'])
            ->assertRedirect('/lupa-password/kode');
        $this->get('/lupa-password/kode')->assertOk();
        $this->post('/lupa-password/kode', ['kode' => '000000'])
            ->assertSessionHasErrors('kode');
        $pesanTakDikenal = (string) session('errors')->first('kode');

        // 2) Nomor terdaftar: pesan harus identik
        $this->post('/lupa-password', ['phone' => '081234567890'])
            ->assertRedirect('/lupa-password/kode');
        $this->get('/lupa-password/kode')->assertOk();
        $this->post('/lupa-password/kode', ['kode' => $this->kodeSalah()])
            ->assertSessionHasErrors('kode');

        $this->assertSame(
            $pesanTakDikenal,
            (string) session('errors')->first('kode'),
            'Pesan "kode salah" harus identik - keberadaan akun tidak bisa ditebak.'
        );
        $this->assertNull(session('recovery_sah_user_id'), 'Nomor tak dikenal tidak pernah membuka sesi sah.');
    }

    /** Buka /lupa-password/kode langsung (tanpa pernah minta kode) = bounce ke form. */
    public function test_halaman_kode_tanpa_pernah_minta_kode_redirect_ke_form(): void
    {
        $this->get('/lupa-password/kode')->assertRedirect('/lupa-password');
    }

    public function test_kode_salah_ditolak(): void
    {
        $this->userAktif();
        $this->post('/lupa-password', ['phone' => '081234567890']);
        $this->get('/lupa-password/kode');

        $this->post('/lupa-password/kode', ['kode' => $this->kodeSalah()])
            ->assertSessionHasErrors('kode');

        $this->assertNull(session('recovery_sah_user_id'));
    }

    public function test_reset_tanpa_sesi_sah_ditolak(): void
    {
        $user = $this->userAktif();

        $this->post('/lupa-password/reset', [
            'password'              => 'barupass123',
            'password_confirmation' => 'barupass123',
        ])->assertRedirect('/lupa-password');

        $this->assertTrue(Hash::check('rahasia123', $user->fresh()->password));
    }

    /** Sesi "sah" hanya berlaku sekali - habis dipakai untuk reset. */
    public function test_sesi_sah_sekali_pakai(): void
    {
        $this->userAktif();
        $this->alurSampaiReset();

        $this->assertNull(session('recovery_sah_user_id'), 'Sesi sah harus hilang setelah dipakai.');

        $this->post('/lupa-password/reset', [
            'password'              => 'lagilagi123',
            'password_confirmation' => 'lagilagi123',
        ])->assertRedirect('/lupa-password');
    }

    public function test_pengiriman_kode_dibatasi_3_kali_per_menit(): void
    {
        $this->userAktif();

        $statusTerakhir = 200;

        for ($i = 0; $i < 4; $i++) {
            $statusTerakhir = $this->post('/lupa-password', ['phone' => '081234567890'])->status();
        }

        $this->assertSame(429, $statusTerakhir, 'Permintaan ke-4 harus ditolak throttle.');
    }

    public function test_password_baru_wajib_huruf_angka_dan_cukup_panjang(): void
    {
        $this->userAktif();
        $this->alurSampaiVerifikasiKode();

        $this->post('/lupa-password/reset', [
            'password'              => 'abcdefghij',
            'password_confirmation' => 'abcdefghij',
        ])->assertSessionHasErrors('password');

        $this->get('/lupa-password/reset')->assertOk();
    }

    public function test_sesi_lain_diputus_setelah_reset(): void
    {
        $user = $this->userAktif();

        DB::table('sessions')->insert([
            'id'            => 'sesi-lain-saat-reset',
            'user_id'       => $user->id,
            'ip_address'    => '10.0.0.8',
            'user_agent'    => 'perangkat-lain',
            'payload'       => base64_encode('a:0:{}'),
            'last_activity' => time(),
        ]);

        $this->alurSampaiReset();

        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-lain-saat-reset']);
    }

    public function test_reset_password_dicatat_di_audit(): void
    {
        $user = $this->userAktif();
        $this->alurSampaiReset();

        $this->assertContains(
            'reset_password',
            \App\Models\MemberActivity::where('user_id', $user->id)->pluck('aksi')->all()
        );
    }

    /** Jalankan alur sampai sesi sah terbentuk (sebelum password diganti). */
    private function alurSampaiVerifikasiKode(): void
    {
        $this->post('/lupa-password', ['phone' => '081234567890']);
        $this->get('/lupa-password/kode');
        $this->post('/lupa-password/kode', ['kode' => $this->kodeTerkirim()]);
    }

    private function alurSampaiReset(): void
    {
        $this->alurSampaiVerifikasiKode();

        $this->post('/lupa-password/reset', [
            'password'              => 'barupass123',
            'password_confirmation' => 'barupass123',
        ])->assertRedirect('/dashboard');
    }

    private function kodeTerkirim(): string
    {
        $pesan = (string) end($this->kirimSms)['message'];

        preg_match('/\b(\d{6})\b/', $pesan, $cocok);

        return $cocok[1] ?? '';
    }

    private function kodeSalah(): string
    {
        return str_pad((string) (((int) $this->kodeTerkirim() + 1) % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
