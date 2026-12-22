<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PhoneVerificationService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pemulihan password via OTP ke nomor HP (keputusan Q6; login kini hanya
 * no HP + password - arahan user 22 Des 2026).
 *
 * Alur 3 langkah: minta kode -> masukkan kode -> tentukan password baru.
 * Pesan respons SELALU sama untuk nomor tak dikenal / akun nonaktif
 * (anti user-enumeration); kode hanya dikirim bila akun valid & aktif.
 */
class PasswordRecoveryController extends Controller
{
    public function __construct(
        private readonly PhoneVerificationService $otp,
        private readonly ActivityLogger $activity,
    ) {
    }

    /** Halaman minta kode. */
    public function create(): View
    {
        return view('auth.lupa_password');
    }

    /** Kirim kode OTP (throttle 3/menit di route). */
    public function kirim(Request $request): RedirectResponse
    {
        // Alur lama dibersihkan - setiap permintaan memulai dari awal.
        // Nomor yang diminta SELALU disimpan (masked) agar halaman kode
        // tampil identik untuk nomor terdaftar maupun tidak (anti-enumerasi).
        session()->forget([
            'recovery_pending_user_id',
            'recovery_sah_user_id',
            'recovery_nomor_tampil',
        ]);

        $request->merge([
            'phone' => PhoneNumber::normalize(trim((string) $request->input('phone'))),
        ]);

        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32', 'regex:/^08[1-9][0-9]{6,11}$/'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex'    => 'Nomor HP tidak valid. Gunakan format Indonesia, contoh 081234567890.',
        ]);

        session(['recovery_nomor_tampil' => PhoneNumber::mask($data['phone'])]);

        $user = User::where('phone', $data['phone'])->first();

        if ($user !== null && $user->is_active) {
            try {
                $this->otp->kirim($user, 'recovery');
                session(['recovery_pending_user_id' => $user->id]);
            } catch (ValidationException) {
                // Kuota/batas tercapai - jangan bocorkan kondisi akun.
            }
        }

        return redirect()->route('password.kode')->with('sukses',
            'Jika nomor terdaftar, kode verifikasi sudah dikirim ke nomor HP Anda.'
        );
    }

    /**
     * Halaman input kode. Tampil SELALU selama user pernah mengirim
     * permintaan (nomor terdaftar atau tidak) - tampilan & pesan identik
     * sehingga keberadaan akun tidak bisa ditebak (anti-enumerasi).
     */
    public function kode(Request $request): View|RedirectResponse
    {
        $tampil = (string) session('recovery_nomor_tampil');
        $user = $this->pending($request);

        // Buka langsung tanpa pernah minta kode - tak ada yang ditampilkan.
        if ($user === null && $tampil === '') {
            return redirect()->route('password.request');
        }

        return view('auth.lupa_kode', [
            'nomor' => $user !== null
                ? PhoneNumber::mask((string) $user->phone)
                : $tampil,
        ]);
    }

    /** Cocokkan kode; bila benar buka sesi sah untuk reset. */
    public function cekKode(Request $request): RedirectResponse
    {
        $user = $this->pending($request);

        $data = $request->validate([
            'kode' => ['required', 'string'],
        ]);

        // Nomor tak dikenal: pesan SAMA persis dengan kode salah pada nomor
        // terdaftar - penyerang tidak bisa membedakan (anti-enumerasi).
        if (! $user || ! $this->otp->verifikasi($user, $data['kode'], 'recovery')) {
            return back()->withErrors([
                'kode' => 'Kode salah atau sudah kedaluwarsa. Periksa kembali atau minta kode baru.',
            ])->withInput();
        }

        session()->forget(['recovery_pending_user_id', 'recovery_nomor_tampil']);
        session(['recovery_sah_user_id' => $user->id]);

        return redirect()->route('password.reset');
    }

    /** Halaman tentukan password baru. */
    public function reset(Request $request): View|RedirectResponse
    {
        if (! $this->sah($request)) {
            return redirect()->route('password.request');
        }

        return view('auth.lupa_reset');
    }

    /** Simpan password baru, putus sesi lain, lalu login. */
    public function simpan(Request $request): RedirectResponse
    {
        $user = $this->sah($request);

        if (! $user) {
            return redirect()->route('password.request');
        }

        $data = $request->validate([
            'password' => [
                'required',
                'confirmed',
                'min:' . max(1, (int) config('member.password.min', 8)),
                ...(config('member.password.letters', true) ? ['regex:/[A-Za-z]/'] : []),
                ...(config('member.password.numbers', true) ? ['regex:/\d/'] : []),
            ],
        ], [
            'password.regex' => 'Password baru harus memiliki kombinasi huruf dan angka.',
        ]);

        $user->forceFill([
            'password'            => $data['password'],
            'password_changed_at' => now(),
        ])->save();

        session()->forget(['recovery_pending_user_id', 'recovery_sah_user_id']);

        Auth::login($user);
        $request->session()->regenerate();

        // Sesudah regenerate: baris sesi baru sudah ber-id lain, sehingga
        // seluruh sesi lama user (perangkat lain) ikut terhapus.
        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->activity->catat($user, 'reset_password', 'Password dipulihkan lewat kode OTP');

        return redirect('/dashboard');
    }

    private function pending(Request $request): ?User
    {
        $id = (int) session('recovery_pending_user_id');

        return $id > 0 ? User::find($id) : null;
    }

    private function sah(Request $request): ?User
    {
        $id = (int) session('recovery_sah_user_id');

        return $id > 0 ? User::find($id) : null;
    }
}
