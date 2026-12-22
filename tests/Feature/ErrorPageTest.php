<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Halaman error harus tampil RAMAH dan konsisten dengan gaya situs
 * (bukan halaman putih bawaan) - error handling "setepat, lengkap,
 * serobust aman mungkin" (arahan user 22 Des 2026).
 */
class ErrorPageTest extends TestCase
{
    public function test_halaman_404_tampil_ramah(): void
    {
        $this->withoutVite();

        $this->get('/halaman-tidak-ada')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan', false);
    }

    public function test_halaman_429_tampil_ramah(): void
    {
        $this->withoutVite();

        $response = null;

        for ($i = 0; $i < 6; $i++) {
            $response = $this->post('/register', []);
        }

        $response->assertStatus(429)->assertSee('Terlalu banyak permintaan', false);
    }

    /** View error wajib lengkap: 404, 419 (CSRF), 429 (throttle), 500 (server). */
    public function test_view_error_lengkap_tersedia(): void
    {
        foreach (['404', '419', '429', '500'] as $kode) {
            $this->assertTrue(
                View::exists("errors.{$kode}"),
                "View errors.{$kode} wajib ada agar halaman error tampil ramah."
            );
        }
    }
}
