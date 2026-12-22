<?php

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Contracts\WhatsappOtpSender;
use App\Services\CloudApiWhatsappOtpSender;
use App\Services\LogSmsSender;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        /*
         * Pengirim SMS: kontrak dipakai agar provider nyata (Android gateway,
         * langkah L10) bisa menggantikan implementasi log tanpa menyentuh
         * alur verifikasi.
         */
        $this->app->bind(SmsSender::class, LogSmsSender::class);

        /*
         * Pengirim OTP WhatsApp: kontrak sama, adapter Cloud API (langkah L9)
         * bisa diganti/mocking tanpa menyentuh OtpChannelManager.
         */
        $this->app->bind(WhatsappOtpSender::class, CloudApiWhatsappOtpSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (self::shouldForceRootUrl((string) config('app.url'))) {
            URL::forceRootUrl(rtrim((string) config('app.url'), '/'));
        }
    }

    /**
     * Root URL dipaksa hanya bila APP_URL punya path sub-direktori
     * (mis. http://localhost/ibgrup di balik proxy Apache). Tanpa path,
     * perilaku URL tetap default — aman untuk testing & produksi di root.
     */
    public static function shouldForceRootUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== '' && $path !== '/';
    }
}
