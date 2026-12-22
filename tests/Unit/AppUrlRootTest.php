<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use PHPUnit\Framework\TestCase;

/**
 * Guard penentu `URL::forceRootUrl()`.
 *
 * Aplikasi dijalankan di balik Apache (localhost/ibgrup) yang mem-proxy ke
 * PHP 8.4, sehingga APP_URL punya path sub-direktori. Root URL dipaksa hanya
 * bila APP_URL benar-benar berpath — aplikasi di root domain (produksi)
 * dan environment testing tetap berperilaku seperti biasa.
 */
class AppUrlRootTest extends TestCase
{
    public function test_app_url_dengan_path_memaksa_root_url(): void
    {
        $this->assertTrue(AppServiceProvider::shouldForceRootUrl('http://localhost/ibgrup'));
        $this->assertTrue(AppServiceProvider::shouldForceRootUrl('https://ibgrup.example/sub/dir/'));
    }

    public function test_app_url_tanpa_path_tidak_memaksa_root_url(): void
    {
        $this->assertFalse(AppServiceProvider::shouldForceRootUrl('http://localhost'));
        $this->assertFalse(AppServiceProvider::shouldForceRootUrl('https://ibgrup.example'));
        $this->assertFalse(AppServiceProvider::shouldForceRootUrl(''));
        $this->assertFalse(AppServiceProvider::shouldForceRootUrl('http://localhost/'));
    }
}
