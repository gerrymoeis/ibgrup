<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Services\LogSmsSender;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class LogSmsSenderTest extends TestCase
{
    public function test_log_sender_terdaftar_sebagai_pengirim_sms(): void
    {
        $this->assertInstanceOf(LogSmsSender::class, app(SmsSender::class));
    }

    /**
     * Nomor tujuan tidak boleh tampil utuh di log (golden rules KEAMANAN DATA).
     */
    public function test_nomor_tujuan_disamarkan_di_log(): void
    {
        Log::spy();

        app(LogSmsSender::class)->send('+6281234567890', 'Kode verifikasi: 123456');

        Log::shouldHaveReceived('info')->once()->withArgs(function (string $pesan, array $konteks): bool {
            $this->assertStringNotContainsString('6281234567890', json_encode($konteks));
            $this->assertStringContainsString('0812', $konteks['to']);
            $this->assertStringContainsString('SMS', $pesan);

            return true;
        });
    }

    /**
     * Di luar lokal, kode OTP TIDAK boleh tertulis mentah di log.
     */
    public function test_kode_otp_disamarkan_sa_log_codes_mati(): void
    {
        config(['member.otp.log_codes' => false]);
        Log::spy();

        app(LogSmsSender::class)->send('+6281234567890', 'Kode verifikasi: 123456');

        Log::shouldHaveReceived('info')->once()->withArgs(function (string $pesan, array $konteks): bool {
            $this->assertStringNotContainsString('123456', $konteks['message']);
            $this->assertStringContainsString('******', $konteks['message']);

            return true;
        });
    }

    /**
     * Di lokal (log_codes=true) kode boleh terbaca agar alur bisa diuji.
     */
    public function test_kode_otp_terbaca_ketika_log_codes_aktif(): void
    {
        config(['member.otp.log_codes' => true]);
        Log::spy();

        app(LogSmsSender::class)->send('+6281234567890', 'Kode verifikasi: 123456');

        Log::shouldHaveReceived('info')->once()->withArgs(function (string $pesan, array $konteks): bool {
            $this->assertStringContainsString('123456', $konteks['message']);

            return true;
        });
    }
}
