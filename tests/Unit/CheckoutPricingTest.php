<?php

namespace Tests\Unit;

use App\Services\CheckoutPricing;
use PHPUnit\Framework\TestCase;

class CheckoutPricingTest extends TestCase
{
    public function test_minor_unit_conversion_preserves_negative_money_values(): void
    {
        $pricing = new CheckoutPricing;

        $this->assertSame('-5.50', $pricing->fromMinorUnits(-550));
        $this->assertSame(-550, $pricing->toMinorUnits('-5.50'));
    }
}
