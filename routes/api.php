<?php

use App\Http\Controllers\WebhookWhatsappController;
use Illuminate\Support\Facades\Route;

/*
 * Webhook WhatsApp Cloud API (L9). Endpoint eksternal dari Meta:
 * stateless (tanpa sesi/CSRF), autentikasi via X-Hub-Signature-256.
 */
Route::get('/webhook/whatsapp', [WebhookWhatsappController::class, 'verifikasi']);
Route::post('/webhook/whatsapp', [WebhookWhatsappController::class, 'terima']);
