<?php

use App\Http\Controllers\RegisterController;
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
