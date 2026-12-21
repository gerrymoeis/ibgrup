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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login identifier ganda: username ATAU nomor HP + password (keputusan Q1).
 *
 * Keamanan: RateLimiter 5 gagal/menit per identifier+IP, pesan gagal generik
 * (anti user-enumeration), cek `is_active` SETELAH password cocok, sesi
 * diregenerasi setelah login (anti session fixation).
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
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:64'],
            'password'   => ['required', 'string'],
        ]);

        $identifier = trim($data['identifier']);
        $kunci = 'login:' . Str::lower($identifier) . '|' . $request->ip();
        $maks = max(1, (int) config('member.login.max_attempts', 5));

        if (RateLimiter::tooManyAttempts($kunci, $maks)) {
            $detik = RateLimiter::availableIn($kunci);

            throw ValidationException::withMessages([
                'identifier' => "Terlalu banyak percobaan. Coba lagi dalam {$detik} detik.",
            ]);
        }

        $user = $this->cari($identifier);

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($kunci, max(1, (int) config('member.login.decay_seconds', 60)));

            // Pesan generik - tidak membedakan "akun tidak ada" vs "salah".
            throw ValidationException::withMessages([
                'identifier' => 'Identifier atau password salah.',
            ]);
        }

        if (! $user->is_active) {
            RateLimiter::hit($kunci, max(1, (int) config('member.login.decay_seconds', 60)));

            // Hanya setelah password cocok - pembuktian kepemilikan akun.
            throw ValidationException::withMessages([
                'identifier' => 'Akun ini tidak aktif. Hubungi admin.',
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

    private function cari(string $identifier): ?User
    {
        $username = Str::lower($identifier);
        $phone = PhoneNumber::normalize($identifier);

        return User::where(function ($query) use ($username, $phone) {
            $query->where('username', $username)
                ->orWhere('phone', $phone);
        })->first();
    }
}
