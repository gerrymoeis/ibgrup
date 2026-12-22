<?php

namespace App\Http\Controllers;

use App\Models\MemberProfile;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Profil member: lihat & edit nama dan alamat (terenkripsi).
 *
 * Nomor HP TIDAK bisa diubah sendiri - hanya lewat alur verifikasi ulang
 * (fase berikutnya). Username sudah dihapus (arahan user 22 Des 2026).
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
            'nama'   => ['required', 'string', 'max:255'],
            'alamat' => ['nullable', 'string', 'max:' . max(1, (int) config('member.profile.max_alamat', 500))],
        ], [
            'nama.required' => 'Nama wajib diisi.',
            'alamat.max'    => 'Alamat maksimal ' . (int) config('member.profile.max_alamat', 500) . ' karakter.',
        ]);

        $user->nama = $data['nama'];
        $user->save();

        MemberProfile::updateOrCreate(
            ['user_id' => $user->id],
            ['alamat' => $data['alamat'] ?? null]
        );

        $this->activity->catat($user, 'ubah_profil', 'Profil diperbarui');

        return redirect()->route('profil.show')->with('sukses', 'Profil berhasil diperbarui.');
    }
}
