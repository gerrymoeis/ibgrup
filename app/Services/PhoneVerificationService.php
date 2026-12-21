<?php

namespace App\Services;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Otp\OtpChannelManager;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Verifikasi nomor telepon via OTP (Fase 1: TANPA email).
 *
 * Keamanan & anti-abuse:
 * - Kode selalu di-hash (bcrypt) - tidak pernah plaintext di database.
 * - Satu kode aktif per permintaan; kode lama langsung dimatikan.
 * - Kuota 4 lapis (lihat config/member.php `otp`): cooldown, per jam,
 *   per hari (per akun), dan batas percobaan per kode.
 * - Pengiriman lewat OtpChannelManager (fallback + fail-closed production).
 * - Nomor tujuan yang tersimpan sudah terenkripsi (cast `encrypted`).
 */
class PhoneVerificationService
{
    public function __construct(
        private readonly OtpChannelManager $otp,
        private readonly ActivityLogger $activity,
    ) {
    }

    /**
     * Buat & kirim kode OTP baru untuk user.
     *
     * @param  string  $konteks  'phone' (verifikasi nomor) atau 'recovery'
     *                           (pemulihan password via no HP).
     */
    public function kirim(User $user, string $konteks = 'phone'): VerificationCode
    {
        $kanal = $konteks === 'recovery' ? 'recovery' : 'phone';

        if (! config('member.verification.phone_enabled', true)) {
            throw ValidationException::withMessages([
                'phone' => 'Verifikasi telepon sedang tidak tersedia. Silakan coba lagi nanti.',
            ]);
        }

        $tujuan = PhoneNumber::normalize((string) $user->phone);

        if (! preg_match('/^(?:\+62|62|0)8[1-9][0-9]{6,11}$/', $tujuan)) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor telepon tidak valid. Gunakan format Indonesia, contoh 081234567890.',
            ]);
        }

        $this->pastikanKuota($user);

        $ttl = max(1, (int) config('member.verification.phone_otp_ttl_minutes', 10));
        $panjang = max(4, (int) config('member.verification.phone_otp_length', 6));
        $kode = str_pad((string) random_int(0, (10 ** $panjang) - 1), $panjang, '0', STR_PAD_LEFT);

        // Satu kode aktif per permintaan - kode sebelumnya langsung dimatikan.
        VerificationCode::where('user_id', $user->id)
            ->where('kanal', $kanal)
            ->whereNull('dipakai_pada')
            ->update(['dipakai_pada' => now()]);

        $record = VerificationCode::create([
            'user_id'          => $user->id,
            'kanal'            => $kanal,
            'tujuan'           => $tujuan,
            'kode_hash'        => Hash::make($kode),
            'kedaluwarsa_pada' => now()->addMinutes($ttl),
            'percobaan'        => 0,
        ]);

        try {
            $hasil = $this->otp->kirim($tujuan, $kode, $konteks, $ttl);
        } catch (Throwable $e) {
            $record->forceFill([
                'status_kirim'  => 'gagal',
                'gagal_alasan'  => mb_substr($e->getMessage(), 0, 240),
                'dipakai_pada'  => now(),
            ])->save();

            $this->activity->catat($user, 'otp_gagal', 'Pengiriman kode OTP gagal', ['konteks' => $konteks]);

            // Pesan ramah tanpa membocorkan detail internal.
            throw ValidationException::withMessages([
                'phone' => 'Kode belum bisa dikirim saat ini. Silakan coba lagi beberapa saat lagi '
                    . 'atau hubungi admin.',
            ]);
        }

        $record->forceFill([
            'kanal_pengiriman' => $hasil['kanal'],
            'status_kirim'     => $hasil['status'],
            'dikirim_pada'     => now(),
        ])->save();

        $this->activity->catat($user, 'otp_dikirim', 'Kode OTP dikirim via ' . $hasil['kanal'], [
            'konteks' => $konteks,
        ]);

        return $record;
    }

    /**
     * Cocokkan kode yang dimasukkan user; tandai sesuai konteks:
     * 'phone' -> nomor terverifikasi; 'recovery' -> hanya membuktikan
     * kontrol nomor (status verifikasi & data akun TIDAK berubah).
     */
    public function verifikasi(User $user, string $kode, string $konteks = 'phone'): bool
    {
        $kanal = $konteks === 'recovery' ? 'recovery' : 'phone';

        $record = $this->cocokkan($user, $kanal, $kode);

        if (! $record) {
            return false;
        }

        $record->forceFill(['dipakai_pada' => now()])->save();

        if ($kanal === 'phone') {
            $user->forceFill(['phone_verified_at' => now()])->save();

            $this->activity->catat($user, 'verifikasi_telepon', 'Nomor telepon berhasil diverifikasi');
        } else {
            $this->activity->catat($user, 'pemulihan_akun', 'Memverifikasi kepemilikan nomor untuk pemulihan akun');
        }

        return true;
    }

    /**
     * Kuota anti-abuse lapis 1-3 (lapis 4 = batas percobaan, di cocokkan).
     */
    private function pastikanKuota(User $user): void
    {
        // Lapis 1: cooldown antar permintaan.
        $cooldown = max(0, (int) config('member.otp.cooldown_seconds', 60));
        $terakhir = VerificationCode::where('user_id', $user->id)->latest('id')->first();

        if ($cooldown > 0 && $terakhir !== null
            && $terakhir->created_at->gt(now()->subSeconds($cooldown))) {
            $sisa = (int) ceil($cooldown - $terakhir->created_at->diffInSeconds(now()));

            throw ValidationException::withMessages([
                'phone' => "Tunggu {$sisa} detik sebelum meminta kode lagi.",
            ]);
        }

        // Lapis 2: batas per jam per akun.
        $perJam = VerificationCode::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($perJam >= (int) config('member.otp.max_per_hour', 3)) {
            throw ValidationException::withMessages([
                'phone' => 'Terlalu banyak permintaan kode. Coba lagi dalam 1 jam.',
            ]);
        }

        // Lapis 3: batas per hari per akun. Fase 1 satu nomor = satu akun
        // (users.phone unique), sehingga kuota per nomor ikut tercakup di sini.
        $perHari = VerificationCode::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        if ($perHari >= (int) config('member.otp.max_per_day', 8)) {
            throw ValidationException::withMessages([
                'phone' => 'Batas permintaan kode harian tercapai. Coba lagi besok.',
            ]);
        }
    }

    /** Cari kode aktif terbaru & cocokkan; kelola penghitung percobaan salah. */
    private function cocokkan(User $user, string $kanal, string $kode): ?VerificationCode
    {
        $record = VerificationCode::where('user_id', $user->id)
            ->where('kanal', $kanal)
            ->whereNull('dipakai_pada')
            ->latest('id')
            ->first();

        if (! $record || $record->kedaluwarsa_pada->isPast()) {
            return null;
        }

        // Lapis 4: batas percobaan salah per kode.
        $maks = max(1, (int) config('member.verification.phone_otp_max_attempts', 5));

        if ($record->percobaan >= $maks) {
            return null;
        }

        if (! Hash::check($kode, $record->kode_hash)) {
            $record->increment('percobaan');

            return null;
        }

        return $record;
    }
}
