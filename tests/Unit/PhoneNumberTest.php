<?php

namespace Tests\Unit;

use App\Support\PhoneNumber;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public function test_normalize_menyeragamkan_format_nomor_indonesia(): void
    {
        $this->assertSame('081234567890', PhoneNumber::normalize('+62812-3456-7890'));
        $this->assertSame('081234567890', PhoneNumber::normalize('6281234567890'));
        $this->assertSame('081234567890', PhoneNumber::normalize('0812 3456 7890'));
        $this->assertSame('081234567890', PhoneNumber::normalize('0812.3456.7890'));
        $this->assertSame('081234567890', PhoneNumber::normalize('0812 (3456) 7890'));
    }

    public function test_normalize_mempertahankan_nomor_yang_sudah_benar(): void
    {
        $this->assertSame('081234567890', PhoneNumber::normalize('081234567890'));
    }

    public function test_tointernational_mengubah_ke_bentuk_62tanpa_tanda(): void
    {
        $this->assertSame('6281234567890', PhoneNumber::toInternational('081234567890'));
        $this->assertSame('6281234567890', PhoneNumber::toInternational('+6281234567890'));
        $this->assertSame('6281234567890', PhoneNumber::toInternational('6281234567890'));
    }

    public function test_mask_menyamarkan_bagian_tengah_nomor(): void
    {
        $this->assertSame('0812*****890', PhoneNumber::mask('081234567890'));
    }

    public function test_mask_pendek_tidak_menghasilkan_nomor_asli(): void
    {
        $this->assertSame('***', PhoneNumber::mask('081'));
    }
}
