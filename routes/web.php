<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfilController;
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
 * Login identifier ganda (username ATAU no HP) + logout. Rate limit login
 * memakai RateLimiter per identifier+IP di dalam controller.
 */
Route::get('/login', [LoginController::class, 'create'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

/*
 * Verifikasi nomor HP via OTP - wajib sebelum masuk dashboard.
 */
Route::get('/verifikasi', [VerifikasiController::class, 'show'])->name('verifikasi.show');
Route::post('/verifikasi', [VerifikasiController::class, 'proses'])->name('verifikasi.proses');
Route::post('/verifikasi/kirim', [VerifikasiController::class, 'kirim'])
    ->middleware('throttle:5,60')
    ->name('verifikasi.kirim');

/*
 * Area member - semua dijaga gerbang `verified.phone`
 * (tamu -> /login; belum verifikasi -> /verifikasi).
 */
Route::middleware('verified.phone')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/profil', [ProfilController::class, 'show'])->name('profil.show');
    Route::patch('/profil', [ProfilController::class, 'update'])->name('profil.update');
    Route::patch('/profil/password', [PasswordController::class, 'update'])->name('profil.password');
});
