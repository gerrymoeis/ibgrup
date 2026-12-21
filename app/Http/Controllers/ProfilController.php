<?php

namespace App\Http\Controllers;

use App\Models\MemberProfile;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Profil member: lihat & edit nama, alamat (terenkripsi), username.
 *
 * Nomor HP TIDAK bisa diubah sendiri - hanya lewat alur verifikasi ulang
 * (fase berikutnya). Username mengikuti keputusan Q2: maks 1x / 30 hari.
 */
class ProfilController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function show(Request $request): View
    {
        return view('profil.show', [
            'user' => $request->user()->load('profil'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'nama'     => ['required', 'string', 'max:255'],
            'alamat'   => ['nullable', 'string', 'max:' . max(1, (int) config('member.profile.max_alamat', 500))],
            'username' => [
                'required',
                'string',
                'min:' . max(3, (int) config('member.profile.min_username', 3)),
                'max:' . (int) config('member.profile.max_username', 64),
                'regex:/^[a-z][a-z0-9_]*$/',
                'unique:users,username,' . $user->id,
            ],
        ], [
            'nama.required'     => 'Nama wajib diisi.',
            'alamat.max'        => 'Alamat maksimal ' . (int) config('member.profile.max_alamat', 500) . ' karakter.',
            'username.regex'    => 'Username hanya boleh huruf kecil, angka, atau underscore, dan diawali huruf.',
            'username.unique'   => 'Username sudah terdaftar. Silakan pilih yang lain.',
        ]);

        $usernameBaru = $data['username'];
        $berubah = $usernameBaru !== $user->username;

        if ($berubah && ! $this->bolehUbahUsername($user)) {
            $hari = max(1, (int) config('member.profile.username_change_cooldown_days', 30));
            $sisa = $this->sisaHariUsername($user, $hari);

            return back()->withErrors([
                'username' => "Username hanya bisa diubah 1x setiap {$hari} hari. "
                    . "Coba lagi dalam {$sisa} hari.",
            ])->withInput();
        }

        $user->nama = $data['nama'];
        $user->username = $usernameBaru;

        if ($berubah) {
            $user->username_changed_at = now();
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            // Race: baris pesaing masuk di antara validasi & save.
            return back()->withErrors([
                'username' => 'Username sudah terdaftar. Silakan pilih yang lain.',
            ])->withInput();
        }

        MemberProfile::updateOrCreate(
            ['user_id' => $user->id],
            ['alamat' => $data['alamat'] ?? null]
        );

        $this->activity->catat($user, 'ubah_profil', 'Profil diperbarui');

        return redirect()->route('profil.show')->with('sukses', 'Profil berhasil diperbarui.');
    }

    /**
     * Q2: username boleh diubah 1x / 30 hari, dihitung dari perubahan
     * TERAKHIR (bukan dari registrasi) - anggota baru boleh langsung
     * menyesuaikan username pilihannya.
     */
    private function bolehUbahUsername(User $user): bool
    {
        if ($user->username_changed_at === null) {
            return true;
        }

        $hari = max(1, (int) config('member.profile.username_change_cooldown_days', 30));

        return $user->username_changed_at->lte(now()->subDays($hari));
    }

    private function sisaHariUsername(User $user, int $hari): int
    {
        $terakhir = $user->username_changed_at ?? $user->created_at;
        $target = $terakhir->copy()->addDays($hari);

        return max(1, (int) ceil(($target->getTimestamp() - now()->getTimestamp()) / 86400));
    }
}
