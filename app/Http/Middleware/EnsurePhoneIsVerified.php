<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang verifikasi nomor HP (alias `verified.phone`).
 *
 * Fase 1: verifikasi HP wajib sebelum masuk area member. Tamu diarahkan ke
 * login; user belum verifikasi diarahkan ke halaman OTP.
 */
class EnsurePhoneIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect('/login');
        }

        if ($user->phone_verified_at === null) {
            return redirect('/verifikasi');
        }

        return $next($request);
    }
}
