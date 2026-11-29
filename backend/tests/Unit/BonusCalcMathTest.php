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

    public function testQuantityTimesPtsAndDashboardSums(): void
    {
        self::assertSame('329.10', BonusCalcMath::moneyString(
            BonusCalcMath::fromCents(BonusCalcMath::quantityTimesPtsCents('10', '32.91') ?? '0')
        ));
        self::assertNull(BonusCalcMath::quantityTimesPtsCents('', '32.91'));
        $lines = [
            ['sec_qty' => '60', 'extra_qty' => '10', 'closing_stock' => '5', 'scheme' => '20+10', 'pts' => '32.91', 'stockist_id' => 1],
            ['sec_qty' => '0', 'extra_qty' => null, 'closing_stock' => null, 'scheme' => '20+10', 'pts' => '32.91', 'stockist_id' => 2],
        ];
        $sums = BonusCalcMath::dashboardSums($lines);
        // Sec. Sales of first line: 1316.40 - 329.10 = 987.30; second line qty 0 -> no stockist, sales 0.
        self::assertSame('60.00', $sums['sales_qty']);
        self::assertSame('987.30', $sums['sales_value']);
        self::assertSame('164.55', $sums['bonus']);
        self::assertSame(1, $sums['active_stockists']);
        self::assertSame(2, $sums['line_count']);
        self::assertSame(1, BonusCalcMath::compareMoney('12.50', '12.00'));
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