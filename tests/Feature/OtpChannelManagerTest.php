<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Contracts\WhatsappOtpSender;
use App\Services\Otp\OtpChannelManager;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class OtpChannelManagerTest extends TestCase
{
    /** @var list<array{to: string, message: string}> */
    private array $kirimSms = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->kirimSms = [];

        $this->app->instance(SmsSender::class, new class($this->kirimSms) implements SmsSender
        {
            public function __construct(private array &$kirimSms) {}

            public function send(string $to, string $message): void
            {
                $this->kirimSms[] = ['to' => $to, 'message' => $message];
            }
        });
    }

    public function test_kirim_lewat_kanal_sms_memakai_kontrak_pengirim(): void
    {
        config(['member.otp.channel' => 'sms', 'member.otp.log_codes' => true]);

        $hasil = app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);

        $this->assertSame('sms', $hasil['kanal']);
        $this->assertSame('terkirim', $hasil['status']);
        $this->assertCount(1, $this->kirimSms);
        $this->assertStringContainsString('123456', $this->kirimSms[0]['message']);
    }

    public function test_kirim_lewat_kanal_whatsapp_memakai_kontrak_pengirim(): void
    {
        config(['member.otp.channel' => 'whatsapp', 'member.otp.fallback' => '']);
        $terkirim = [];

        $this->app->instance(WhatsappOtpSender::class, new class($terkirim) implements WhatsappOtpSender
        {
            public function __construct(private array &$terkirim) {}

            public function send(string $to, string $kode): void
            {
                $this->terkirim[] = ['to' => $to, 'kode' => $kode];
            }
        });

        $hasil = app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);

        $this->assertSame('whatsapp', $hasil['kanal']);
        $this->assertSame('terkirim', $hasil['status']);
        $this->assertSame([['to' => '+6281234567890', 'kode' => '123456']], $terkirim);
    }

    public function test_kirim_lewat_kanal_log_hanya_diperbolehkan_di_lokal(): void
    {
        config(['member.otp.channel' => 'log', 'member.otp.log_codes' => true]);
        Log::spy();

        $hasil = app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);

        $this->assertSame('log', $hasil['kanal']);
        $this->assertCount(0, $this->kirimSms);
    }

    /**
     * Fail-closed: kanal log DITOLAK di production agar OTP tidak bocor ke log.
     */
    public function test_kanal_log_ditolak_di_production(): void
    {
        config(['member.otp.channel' => 'log', 'member.otp.fallback' => '']);
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);
    }

    public function test_fallback_dipakai_ketika_kanal_utama_gagal(): void
    {
        config(['member.otp.channel' => 'whatsapp', 'member.otp.fallback' => 'sms', 'member.otp.log_codes' => true]);
        Log::spy();

        $hasil = app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);

        $this->assertSame('sms', $hasil['kanal'], 'Kanal cadangan harus dipakai bila kanal utama gagal.');
        $this->assertCount(1, $this->kirimSms);
    }

    public function test_semua_kanal_gagal_melempar_exception(): void
    {
        config(['member.otp.channel' => 'whatsapp', 'member.otp.fallback' => 'whatsapp']);
        Log::spy();

        $this->expectException(RuntimeException::class);

        app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);
    }

    public function test_kanal_tidak_dikenal_melempar_exception(): void
    {
        config(['member.otp.channel' => 'pigeon', 'member.otp.fallback' => '']);
        Log::spy();

        $this->expectException(RuntimeException::class);

        app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);
    }

    /**
     * Nomor tujuan tidak boleh tampil utuh saat kegagalan dicatat.
     */
    public function test_nomor_disamarkan_pada_log_kegagalan(): void
    {
        config(['member.otp.channel' => 'whatsapp', 'member.otp.fallback' => '']);
        Log::spy();

        try {
            app(OtpChannelManager::class)->kirim('+6281234567890', '123456', 'verifikasi', 10);
            $this->fail('Seharusnya melempar exception.');
        } catch (RuntimeException) {
            // diharapkan
        }

        Log::shouldHaveReceived('warning')->atLeast()->once()->withArgs(
            function (string $pesan, array $konteks): bool {
                $this->assertStringNotContainsString('6281234567890', json_encode($konteks));

                return true;
            }
        );
    }
}
