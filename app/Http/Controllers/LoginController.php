<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login: nomor HP + password saja (arahan user 22 Des 2026 - username dihapus).
 *
 * Keamanan: normalisasi nomor SEBELUM validasi & pencarian (format `+62...`,
 * `62...`, `08...` diterima), RateLimiter 5 gagal/menit per nomor+IP, pesan
 * gagal generik (anti user-enumeration), cek `is_active` SETELAH password
 * cocok, sesi diregenerasi setelah login (anti session fixation).
 */
class LoginController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect('/dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'phone' => PhoneNumber::normalize(trim((string) $request->input('phone'))),
        ]);

        $data = $request->validate([
            'phone'    => ['required', 'string', 'max:32', 'regex:/^08[1-9][0-9]{6,11}$/'],
            'password' => ['required', 'string'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex'    => 'Nomor HP tidak valid. Gunakan format Indonesia, contoh 081234567890.',
        ]);

        $telepon = $data['phone'];
        $kunci = 'login:' . $telepon . '|' . $request->ip();
        $maks = max(1, (int) config('member.login.max_attempts', 5));

        if (RateLimiter::tooManyAttempts($kunci, $maks)) {
            $detik = RateLimiter::availableIn($kunci);

            throw ValidationException::withMessages([
                'phone' => "Terlalu banyak percobaan. Coba lagi dalam {$detik} detik.",
            ]);
        }

        $user = User::where('phone', $telepon)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($kunci, max(1, (int) config('member.login.decay_seconds', 60)));

            // Pesan generik - tidak membedakan "akun tidak ada" vs "salah".
            throw ValidationException::withMessages([
                'phone' => 'Nomor HP atau password salah.',
            ]);
        }

        if (! $user->is_active) {
            RateLimiter::hit($kunci, max(1, (int) config('member.login.decay_seconds', 60)));

            // Hanya setelah password cocok - pembuktian kepemilikan akun.
            throw ValidationException::withMessages([
                'phone' => 'Akun ini tidak aktif. Hubungi admin.',
            ]);
        }

        RateLimiter::clear($kunci);

        Auth::login($user);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->activity->catat($user, 'login', 'Berhasil masuk');

        return redirect('/dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
