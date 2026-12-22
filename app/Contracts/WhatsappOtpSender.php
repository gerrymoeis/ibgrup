<?php

namespace App\Contracts;

/**
 * Kontrak pengirim kode OTP via WhatsApp.
 *
 * Implementasi default `CloudApiWhatsappOtpSender` (Cloud API Meta, langkah
 * L9). TTL template authentication diatur saat PEMBUATAN template oleh Meta
 * (default 10 menit) - bukan saat kirim - sehingga tidak ada parameter TTL.
 */
interface WhatsappOtpSender
{
    /** Lempar RuntimeException bila pengiriman gagal (dipakai fallback). */
    public function send(string $to, string $kode): void;
}
