<?php

use App\Http\Controllers\LoginController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\VerifikasiController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/*
 * Fase 1: pendaftaran tanpa pilihan toko (membership berlaku semua cabang).
 * Throttle per IP menekan register massal (risiko R4).
 */
Route::get('/register', [RegisterController::class, 'create'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])
    ->middleware('throttle:5,60')
    ->name('register.store');

/*
 * Verifikasi nomor HP via OTP - wajib sebelum masuk dashboard.
 */
Route::get('/verifikasi', [VerifikasiController::class, 'show'])->name('verifikasi.show');
Route::post('/verifikasi', [VerifikasiController::class, 'proses'])->name('verifikasi.proses');
Route::post('/verifikasi/kirim', [VerifikasiController::class, 'kirim'])
    ->middleware('throttle:5,60')
    ->name('verifikasi.kirim');

/*
 * Login identifier ganda (username ATAU no HP) + logout. Rate limit login
 * memakai RateLimiter per identifier+IP di dalam controller.
 */
Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

/*
 * Dashboard member - gerbang `verified.phone`.
 * (Konten lengkap: langkah L7)
 */
Route::get('/dashboard', function () {
    return response('Dashboard ibgrup', 200);
})->middleware('verified.phone')->name('dashboard');
