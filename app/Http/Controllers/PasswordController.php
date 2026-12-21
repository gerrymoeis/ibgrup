<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Ganti password (konfirmasi "sudo" = password lama wajib).
 *
 * Setelah berhasil: semua sesi LAIN diputus (tabel `sessions`, driver
 * database) - sesi saat ini tetap login. Password lama tidak pernah
 * dicatat di mana pun selain dicek.
 */
class PasswordController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'password_lama' => ['required', 'string'],
            'password'      => [
                'required',
                'confirmed',
                'different:password_lama',
                'min:' . max(1, (int) config('member.password.min', 8)),
                ...(config('member.password.letters', true) ? ['regex:/[A-Za-z]/'] : []),
                ...(config('member.password.numbers', true) ? ['regex:/\d/'] : []),
            ],
        ], [
            'password_lama.required' => 'Password lama wajib diisi.',
            'password.different'     => 'Password baru harus berbeda dari password lama.',
            'password.regex'         => 'Password baru harus memiliki kombinasi huruf dan angka.',
        ]);

        if (! Hash::check($data['password_lama'], $user->password)) {
            return back()->withErrors(['password_lama' => 'Password lama salah.'])->withInput();
        }

        $user->forceFill([
            'password'            => $data['password'],
            'password_changed_at' => now(),
        ])->save();

        // Putus semua sesi lain (browser/perangkat lain) - sesi database.
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $this->activity->catat($user, 'ganti_password', 'Password berhasil diubah');

        return redirect()->route('profil.show')
            ->with('sukses', 'Password berhasil diubah. Perangkat lain sudah keluar otomatis.');
    }
}
