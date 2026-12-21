<?php

namespace App\Contracts;

/**
 * Kontrak pengirim SMS.
 *
 * Implementasi default `LogSmsSender` (lokal/development). Untuk production,
 * provider SMS nyata (Android gateway - langkah L10) didaftarkan ulang di
 * container tanpa mengubah alur verifikasi.
 */
interface SmsSender
{
    public function send(string $to, string $message): void;
}
