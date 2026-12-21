<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\PhoneVerificationService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Alur verifikasi nomor HP via OTP (Fase 1: wajib sebelum masuk dashboard).
 *
 * Pengguna ditentukan dari sesi login ATAU penanda `otp_pending_user_id`
 * yang dibuat saat pendaftaran - sehingga auto-login terjadi SETELAH kode
 * berhasil (keputusan alur L4/L5).
 */
class VerifikasiController extends Controller
{
    public function __construct(private readonly PhoneVerificationService $otp)
    {
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->pengguna($request);

        if (! $user) {
            return redirect('/register');
        }

        if ($user->phone_verified_at !== null) {
            return redirect('/dashboard');
        }

        // Kirim kode pertama otomatis; kunjungan ulang tidak mengirim ulang
        // selama masih ada kode aktif.
        if (! $this->adaKodeAktif($user)) {
            try {
                $this->otp->kirim($user);
            } catch (ValidationException $e) {
                // Cooldown/kuota tercapai - halaman tetap tampil dengan pesan.
                return view('auth.verifikasi', [
                    'nomor' => PhoneNumber::mask((string) $user->phone),
                    'pesan' => $e->errors()['phone'][0] ?? 'Kode tidak bisa dikirim saat ini.',
                ]);
            }
        }

        return view('auth.verifikasi', [
            'nomor' => PhoneNumber::mask((string) $user->phone),
            'pesan' => null,
        ]);
    }

    public function kirim(Request $request): RedirectResponse
    {
        $user = $this->pengguna($request);

        if (! $user) {
            return redirect('/register');
        }

        if ($user->phone_verified_at !== null) {
            return redirect('/dashboard');
        }

        try {
            $this->otp->kirim($user);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('sukses', 'Kode verifikasi baru sudah dikirim.');
    }

    public function proses(Request $request): RedirectResponse
    {
        $user = $this->pengguna($request);

        if (! $user) {
            return redirect('/register');
        }

        if ($user->phone_verified_at !== null) {
            return redirect('/dashboard');
        }

        $data = $request->validate([
            'kode' => ['required', 'string'],
        ]);

        if (! $this->otp->verifikasi($user, $data['kode'])) {
            return back()->withErrors([
                'kode' => 'Kode salah atau sudah kedaluwarsa. Periksa kembali atau minta kode baru.',
            ])->withInput();
        }

        // Berhasil: login, regenerasi sesi (anti session fixation), hapus penanda.
        Auth::login($user);
        $request->session()->regenerate();
        session()->forget('otp_pending_user_id');

        return redirect('/dashboard');
    }

    private function pengguna(Request $request): ?User
    {
        return $request->user() ?? User::find((int) session('otp_pending_user_id'));
    }

    private function adaKodeAktif(User $user): bool
    {
        return VerificationCode::where('user_id', $user->id)
            ->where('kanal', 'phone')
            ->whereNull('dipakai_pada')
            ->where('kedaluwarsa_pada', '>', now())
            ->exists();
    }
}
