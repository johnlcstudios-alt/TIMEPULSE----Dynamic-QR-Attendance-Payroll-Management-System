<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Money;
use Tests\TestCase;

final class MoneyTest extends TestCase
{
    public function testAdditionIsDecimalSafe(): void
    {
        // 0.1 + 0.2 in binary floating point is 0.30000000000000004; BCMath is exact.
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('1000.05', Money::add('999.99', '0.06'));
        $this->assertSame('0.00', Money::add('0.00', '0.00'));
    }

    public function testSubtractionCanGoNegative(): void
    {
        $this->assertSame('-5.00', Money::sub('10.00', '15.00'));
        $this->assertSame('0.00', Money::sub('15.00', '15.00'));
    }

    public function testMultiplicationRoundsHalfUpToMoneyScale(): void
    {
        $this->assertSame('125.00', Money::mulMoney('100.00', '1.25'));
        $this->assertSame('12.35', Money::mulMoney('8.23', '1.5'));
        // 10.005 -> rounds at 2dp
        $this->assertSame('10.01', Money::round('10.005'));
    }

    public function testDivisionProducesIntermediatePrecision(): void
    {
        $this->assertSame('33.33', Money::round(Money::div('100', '3', 6)));
        $this->assertSame('0.00', Money::div('100', '0', 2)); // division by zero guarded
    }

    public function testComparisons(): void
    {
        $this->assertTrue(Money::greaterThan('0.01', '0.00'));
        $this->assertTrue(Money::lessThan('0.00', '0.01'));
        $this->assertTrue(Money::isZero('0.00'));
        $this->assertSame('5.00', Money::max('5.00', '3.00'));
        $this->assertSame('3.00', Money::min('5.00', '3.00'));
    }

    public function testSumHandlesManyValues(): void
    {
        $this->assertSame('6.00', Money::sum(['1.00', '2.00', '3.00']));
        $this->assertSame('0.00', Money::sum([]));
    }

    public function testNonNumericInputBecomesZero(): void
    {
        $this->assertSame('0.00', Money::of('abc'));
        $this->assertSame('0.00', Money::of(null));
        $this->assertSame('0.00', Money::of(''));
        $this->assertSame('123.46', Money::of('123.456'));
    }
}
