<?php

namespace Tests\Unit;

use App\Support\Money;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_formats_usd_amounts_with_consistent_signs(): void
    {
        config()->set('app.locale', 'en');
        config()->set('app.currency', 'USD');

        $this->assertSame('$1,234.50', Money::format(1234.5));
        $this->assertSame('−$100.00', Money::format(-100));
        $this->assertSame('+$100.00', Money::format(100, true));
    }

    public function test_formats_french_euro_amounts(): void
    {
        config()->set('app.locale', 'fr_FR');
        config()->set('app.currency', 'EUR');

        $this->assertSame('1 234,50 €', Money::format(1234.5));
        $this->assertSame('−100,00 €', Money::format(-100));
        $this->assertSame('+100,00 €', Money::format(100, true));
    }

    public function test_supports_currency_codes_without_a_symbol_map(): void
    {
        config()->set('app.locale', 'en');
        config()->set('app.currency', 'CAD');

        $this->assertSame('CAD 1,234.50', Money::format(1234.5));
    }
}
