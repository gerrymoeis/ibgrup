<?php

namespace App\Services;

use App\Contracts\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;

/**
 * Implementasi SMS default untuk lokal/development.
 *
 * Kode OTP HANYA ditulis mentah bila `member.otp.log_codes` true (default
 * hanya `APP_ENV=local`). Di tempat lain kode disamarkan, dan kanal `log`
 * ditolak total oleh `OtpChannelManager` di production (fail-closed) -
 * golden rules: secret tidak pernah bocor ke log.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message): void
    {
        if (! config('member.otp.log_codes', false)) {
            $message = preg_replace('/\b\d{4,8}\b/', '******', $message) ?? $message;
        }

        Log::info('SMS (log sender)', [
            'to'      => PhoneNumber::mask($to),
            'message' => $message,
        ]);
    }
}
