<?php

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Services\LogSmsSender;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
