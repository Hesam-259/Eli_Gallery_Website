<?php

namespace Tests\Unit;

use App\Support\Jalali;
use App\Support\Persian;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class PersianTest extends TestCase
{
    public function test_normalizes_arabic_and_persian_characters(): void
    {
        $this->assertSame(Persian::normalize('علي'), 'علی');
        $this->assertSame(Persian::normalize('كتاب'), 'کتاب');
        $this->assertSame(Persian::normalize('۱۲۳'), '123');
        $this->assertSame(Persian::normalize('  پیراهن   ابریشمی '), 'پیراهن ابریشمی');
    }

    public function test_converts_digits(): void
    {
        $this->assertSame('12345', Persian::toLatinDigits('۱۲۳۴5'));
        $this->assertSame('۱۲۳', Persian::digits(123));
        $this->assertSame('123', Persian::digits(123, 'en'));
        $this->assertStringContainsString('تومان', Persian::price(1500000));
    }

    public function test_normalizes_mobile_numbers(): void
    {
        $this->assertSame('09123456789', Persian::mobile('۰۹۱۲ ۳۴۵ ۶۷۸۹'));
        $this->assertSame('09123456789', Persian::mobile('+989123456789'));
        $this->assertSame('09123456789', Persian::mobile('9123456789'));
        $this->assertNull(Persian::mobile('12345'));
        $this->assertTrue(Persian::isValidMobile('09123456789'));
        $this->assertFalse(Persian::isValidMobile('0912345678'));
        $this->assertSame('0912***789', Persian::maskMobile('09123456789'));
    }

    public function test_jalali_conversion_roundtrip(): void
    {
        [$jy, $jm, $jd] = Jalali::fromGregorian(2024, 3, 20);
        $this->assertSame([1403, 1, 1], [$jy, $jm, $jd]);
        $this->assertSame([2024, 3, 20], Jalali::toGregorian(1403, 1, 1));
        [$gy, $gm, $gd] = Jalali::toGregorian(1402, 12, 29);
        $this->assertSame([2024, 3, 19], [$gy, $gm, $gd]);
    }

    public function test_jalali_format_persian_digits(): void
    {
        $date = Carbon::create(2024, 3, 20, 10, 30);
        $this->assertSame('۱۴۰۳/۰۱/۰۱', Jalali::format($date, false));
        $this->assertStringContainsString('فروردین', Jalali::long($date));
    }
}
