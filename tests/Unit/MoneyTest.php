<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_format_uses_french_thousands_and_decimal_separators(): void
    {
        $this->assertSame('1 560,00 €', Money::format(1560));
        $this->assertSame('45,00 €', Money::format(45));
        $this->assertSame('5 544,13 €', Money::format(5544.13));
        $this->assertSame('0,00 €', Money::format(null));
        $this->assertSame('-12,50 €', Money::format(-12.5));
    }

    public function test_amount_omits_the_euro_sign_for_labelled_contexts(): void
    {
        $this->assertSame('1 560,00', Money::amount(1560));
    }
}
