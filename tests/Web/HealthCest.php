<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class HealthCest
{
    public function base(WebTester $I): void
    {
        $I->amOnPage('/api/v1/health');
        $I->canSeeResponseCodeIs(200);
        $I->seeInSource('{"status":"ok"}');
    }
}
