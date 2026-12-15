<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class EventQueryCest
{
    public function archiveYearRequiresPastPeriod(WebTester $I): void
    {
        $I->amOnPage('/api/v1/events?year=2026');
        $I->canSeeResponseCodeIs(422);
        $I->seeInSource('"code":"VALIDATION_ERROR"');
        $I->seeInSource('"fields":{"year":');
    }

    public function malformedCursorIsRejected(WebTester $I): void
    {
        $I->amOnPage('/api/v1/events?cursor=invalid%3F');
        $I->canSeeResponseCodeIs(422);
        $I->seeInSource('"fields":{"cursor":');
    }
}
