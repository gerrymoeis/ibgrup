<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Peran user
    |--------------------------------------------------------------------------
    | Disimpan sebagai string di `users.peran` (bukan enum) sehingga
    | penambahan peran cukup lewat config + data.
    | Fase 1 HANYA memakai `member`; `admin` disiapkan untuk fase berikutnya.
    */
    'roles' => ['member', 'admin'],

    'default_role' => 'member',

    'role_labels' => [
        'member' => 'Member',
        'admin'  => 'Admin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Profil
    |--------------------------------------------------------------------------
    */
    'profile' => [
        'max_alamat' => 500,
        'max_nama'   => 255,
        'min_username' => 3,
        'max_username' => 64,
        /*
         * Username boleh diubah 1x dalam 30 hari (keputusan user Q2,
         * 21 Des 2026) - menekan abuse identitas.
         */
        'username_change_cooldown_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Verifikasi nomor telepon
    |--------------------------------------------------------------------------
    | Fase 1: verifikasi HP WAJIB untuk masuk dashboard; TANPA email.
    */
    'verification' => [
        'phone_enabled'                => (bool) env('MEMBER_PHONE_VERIFICATION_ENABLED', true),
        'phone_required_for_dashboard' => (bool) env('MEMBER_PHONE_VERIFICATION_REQUIRED', true),
        'phone_otp_length'             => 6,
        'phone_otp_ttl_minutes'        => 10,
        'phone_otp_max_attempts'       => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | OTP - kanal pengiriman
    |--------------------------------------------------------------------------
    | `channel`  : sms | whatsapp | log
    | `fallback` : kanal cadangan bila kanal utama gagal (kosong = tanpa cadangan)
    | `log_codes`: kode tertulis mentah di log HANYA bila true (default lokal).
    |
    | PENTING: di production kanal `log` DITOLAK (fail-closed) - lihat
    | `OtpChannelManager` - agar OTP tidak pernah bocor ke log.
    |
    | CATATAN KUOTA (4 lapis, lihat PhoneVerificationService):
    | 1. cooldown antar permintaan (cooldown_seconds)
    | 2. batas per jam per akun (max_per_hour)
    | 3. batas per hari per akun (max_per_day) - Fase 1 satu nomor = satu
    |    akun (users.phone unique), jadi kuota per nomor ikut tercakup
    | 4. batas percobaan kode (member.verification.phone_otp_max_attempts)
    */
    'otp' => [
        'channel'               => env('OTP_CHANNEL', 'log'),
        'fallback'              => env('OTP_FALLBACK', ''),
        'timeout_seconds'       => (int) env('OTP_TIMEOUT_SECONDS', 8),
        'log_codes'             => (bool) env('OTP_LOG_CODES', env('APP_ENV') === 'local'),
        'cooldown_seconds'      => (int) env('OTP_COOLDOWN_SECONDS', 60),
        'max_per_hour'          => (int) env('OTP_MAX_PER_HOUR', 3),
        'max_per_day'           => (int) env('OTP_MAX_PER_DAY', 8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Login
    |--------------------------------------------------------------------------
    | Identifier: username ATAU nomor HP (keputusan user Q1, 21 Des 2026).
    */
    'login' => [
        'max_attempts'  => 5,
        'decay_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Password
    |--------------------------------------------------------------------------
    */
    'password' => [
        'min'      => (int) env('MEMBER_PASSWORD_MIN', 8),
        'letters'  => (bool) env('MEMBER_PASSWORD_LETTERS', true),
        'numbers'  => (bool) env('MEMBER_PASSWORD_NUMBERS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pemulihan akun (lupa password via OTP ke no HP)
    |--------------------------------------------------------------------------
    */
    'recovery' => [
        'code_ttl_minutes'    => 10,
        'session_ttl_minutes' => 15,
    ],
];
