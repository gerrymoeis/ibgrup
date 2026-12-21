<?php

namespace App\Services;

use App\Models\MemberActivity;
use App\Models\User;

/**
 * Pencatat audit log member (tabel `member_activities`).
 *
 * DILARANG mencatat password, token, atau kode OTP di `meta` - kolom ini
 * terenkripsi, tapi aturan "secret tidak pernah tertulis" berlaku tetap.
 */
class ActivityLogger
{
    public function catat(User $user, string $aksi, string $pesan, array $meta = []): void
    {
        MemberActivity::create([
            'user_id' => $user->id,
            'aksi'    => $aksi,
            'meta'    => array_merge(['pesan' => $pesan], $meta),
            'ip'      => request()->ip(),
        ]);
    }
}
