<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\BonusCalcMath;
use PHPUnit\Framework\TestCase;

final class BonusCalcMathTest extends TestCase
{
    public function testFinancialYearAndMonth(): void
    {
        self::assertSame('2026-27', BonusCalcMath::financialYear('2026-27'));
        self::assertSame('2099-00', BonusCalcMath::financialYear('2099-00'));
        self::assertSame(BonusCalcMath::DEFAULT_YEAR, '2026-27');
        self::assertNull(BonusCalcMath::financialYear('2026-2027'));
        self::assertNull(BonusCalcMath::financialYear('2026-28'));
        self::assertNull(BonusCalcMath::financialYear('1999-00'));
        self::assertSame(4, BonusCalcMath::month('4'));
        self::assertSame(12, BonusCalcMath::month(12));
        self::assertNull(BonusCalcMath::month('04'));
        self::assertNull(BonusCalcMath::month('13'));
        self::assertSame('April', BonusCalcMath::MONTHS[4]);
    }

    public function testQuantityRules(): void
    {
        self::assertSame(['10.50', null], BonusCalcMath::quantity('10.5', 'OP'));
        self::assertSame(['10.00', null], BonusCalcMath::quantity(10, 'OP'));
        self::assertSame(['0.00', null], BonusCalcMath::quantity('', 'OP'));
        self::assertSame(['0.00', null], BonusCalcMath::quantity(null, 'OP'));
        self::assertSame('OP cannot be negative.', BonusCalcMath::quantity('-1', 'OP')[1]);
        self::assertSame('OP must be a number with at most two decimal places.', BonusCalcMath::quantity('1.234', 'OP')[1]);
        self::assertSame('OP must be a number with at most two decimal places.', BonusCalcMath::quantity('10.', 'OP')[1]);
        self::assertSame('OP is too large.', BonusCalcMath::quantity('10000000000.00', 'OP')[1]);
        self::assertSame(['9999999999.99', null], BonusCalcMath::quantity('9999999999.99', 'OP'));
    }

    public function testTotalProductAndBonusRounding(): void
    {
        self::assertSame('15.50', BonusCalcMath::totalProduct('10.00', '5.50'));
        self::assertSame('4.00', BonusCalcMath::totalProduct('1.25', '2.75'));
        self::assertSame(['320.00', null], BonusCalcMath::bonusAmount('4.00', '80.00'));
        self::assertSame(['805.00', null], BonusCalcMath::bonusAmount('10.00', '80.50'));
        self::assertSame(['1.21', null], BonusCalcMath::bonusAmount('1.10', '1.10'));
        // 0.05 × 0.10 = 0.005, half up to 0.01. 0.04 × 0.10 = 0.004, stays 0.00.
        self::assertSame(['0.01', null], BonusCalcMath::bonusAmount('0.05', '0.10'));
        self::assertSame(['0.00', null], BonusCalcMath::bonusAmount('0.04', '0.10'));
        self::assertSame(['0.00', null], BonusCalcMath::bonusAmount('4.00', null));
        self::assertSame(['0.00', null], BonusCalcMath::bonusAmount('4.00', ''));
        self::assertSame('341.00', BonusCalcMath::sum(['320.00', '21.00']));
        self::assertSame('0.00', BonusCalcMath::sum([null, '']));
        self::assertSame('9999999999.99', BonusCalcMath::bonusAmount('9999999999.99', '1.00')[0]);
        self::assertSame('Bonus amount is too large.', BonusCalcMath::bonusAmount('9999999999.99', '9999999999.99')[1]);
    }

    /** Same cases as frontend/src/utils/bonus.test.js (Sec. Total Value - Extra Value). */
    public function testSecSalesValueMatchesTheFrontendRules(): void
    {
        // 60 / 30 x 20 x 32.91 = 1316.40 ; Extra 10 x 32.91 = 329.10 ; difference 987.30.
        self::assertSame('98730', BonusCalcMath::secSalesCents('60.00', '20+10', '32.91', '10.00'));
        self::assertSame('131640', BonusCalcMath::secSalesCents('60.00', '20 + 10', '32.91', null));
        self::assertSame('131640', BonusCalcMath::secSalesCents('60.00', '20+10', '32.91', ''));
        // A fraction is kept: 45 / 30 = 1.5 x 20 = 30 x 32.91 = 987.30.
        self::assertSame('98730', BonusCalcMath::secSalesCents('45.00', '20+10', '32.91', null));
        // Half up to two places: 1 / 3 x 1 x 0.05 = 0.01666 -> 0.02 ; 1 / 3 x 1 x 0.04 = 0.0133 -> 0.01.
        self::assertSame('2', BonusCalcMath::secSalesCents('1.00', '1+2', '0.05', null));
        self::assertSame('1', BonusCalcMath::secSalesCents('1.00', '1+2', '0.04', null));
        // A negative result is kept.
        self::assertSame('-4900', BonusCalcMath::secSalesCents('1.00', '1+9', '10.00', '5.00'));
        // No value: blank Sec. Qty, blank PTS, or a scheme that is not "paid+free".
        self::assertNull(BonusCalcMath::secSalesCents(null, '20+10', '32.91', '10.00'));
        self::assertNull(BonusCalcMath::secSalesCents('60.00', '20+10', null, '10.00'));
        self::assertNull(BonusCalcMath::secSalesCents('60.00', '20', '32.91', null));
        self::assertNull(BonusCalcMath::secSalesCents('60.00', null, '32.91', null));
        self::assertNull(BonusCalcMath::secSalesCents('60.00', '0+0', '32.91', null));
        // Large quantities stay exact (more digits than a PHP int holds when multiplied).
        self::assertSame('9999999999980000000000', BonusCalcMath::secSalesCents('9999999999.99', '1+0', '9999999999.99', null));
    }

    public function testSumSignedCentsKeepsNegativesAndDashesAnEmptyMonth(): void
    {
        self::assertSame('1267.40', BonusCalcMath::sumSignedCents(['131640', '-4900', null]));
        self::assertSame('-12.50', BonusCalcMath::sumSignedCents(['-1250']));
        self::assertSame('0.00', BonusCalcMath::sumSignedCents(['500', '-500']));
        self::assertNull(BonusCalcMath::sumSignedCents([null, null]));
        self::assertNull(BonusCalcMath::sumSignedCents([]));
    }
}