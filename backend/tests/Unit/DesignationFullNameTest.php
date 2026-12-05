<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SalesEmployeeService;
use PHPUnit\Framework\TestCase;

final class DesignationFullNameTest extends TestCase
{
    public function testKnownCodesReturnTheStoredFullTitle(): void
    {
        self::assertSame('Business Officer', SalesEmployeeService::designationFullName('BO'));
        self::assertSame('Area Business Manager', SalesEmployeeService::designationFullName('ABM'));
        self::assertSame('General Manager', SalesEmployeeService::designationFullName('GM'));
        self::assertSame('Zonal Sales Manager', SalesEmployeeService::designationFullName('ZSM'));
        self::assertSame('Direct Sales Manager', SalesEmployeeService::designationFullName('DSM'));
        self::assertSame('Region Business Manager', SalesEmployeeService::designationFullName('RBM'));
        self::assertSame('Deputy Business Manager', SalesEmployeeService::designationFullName('DBM'));
    }

    public function testUnknownOrEmptyCodesAreNotGuessed(): void
    {
        self::assertNull(SalesEmployeeService::designationFullName(null));
        self::assertNull(SalesEmployeeService::designationFullName(''));
        self::assertNull(SalesEmployeeService::designationFullName('XYZ'));
    }
}
