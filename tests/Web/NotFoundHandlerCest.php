<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class NotFoundHandlerCest
{
    public function nonExistentPage(WebTester $I): void
    {
        $I->amOnPage('/api/v1/non-existent-route');
        $I->canSeeResponseCodeIs(404);
        $I->seeInSource('"code":"NOT_FOUND"');
    }

    public function root(WebTester $I): void
    {
        $I->amOnPage('/');
        $I->canSeeResponseCodeIs(404);
        $I->seeInSource('"code":"NOT_FOUND"');
    }
}
