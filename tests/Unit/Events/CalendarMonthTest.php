<?php

declare(strict_types=1);

namespace App\Tests\Unit\Events;

use App\Modules\Events\Application\CalendarMonth;
use Codeception\Test\Unit;

final class CalendarMonthTest extends Unit
{
    public function testBoundsCoverTheEntireLocalLeapMonth(): void
    {
        $month = CalendarMonth::parse('2028-02');

        self::assertNotNull($month);
        self::assertSame(['2028-02-01', '2028-03-01'], $month->bounds());
    }

    public function testRejectsInvalidOrNonCanonicalMonths(): void
    {
        foreach (['2028-2', '2028-00', '2028-13', '0000-01', '2028-02-01', ['2028-02'], null] as $input) {
            self::assertNull(CalendarMonth::parse($input));
        }
    }
}
