<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class AccountAccessCest
{
    public function guestCannotOpenAccount(WebTester $I): void
    {
        $I->amOnPage('/api/v1/me');
        $I->canSeeResponseCodeIs(401);
        $I->seeInSource('"code":"AUTH_REQUIRED"');

        $I->amOnPage('/api/v1/me/access');
        $I->canSeeResponseCodeIs(401);
        $I->seeInSource('"code":"AUTH_REQUIRED"');

        $I->amOnPage('/api/v1/me/applications?type=speaker');
        $I->canSeeResponseCodeIs(401);
        $I->seeInSource('"code":"AUTH_REQUIRED"');
    }

    public function sessionMutationsRequireCsrf(WebTester $I): void
    {
        $I->amOnPage('/api/v1/auth/csrf');
        $I->canSeeResponseCodeIs(200);
        $I->seeInSource('"token":');
        $I->seeCookie('sitc_session');

        $I->sendAjaxPostRequest('/api/v1/auth/login');
        $I->canSeeResponseCodeIs(403);
        $I->seeInSource('"code":"CSRF_INVALID"');

        $I->sendAjaxPostRequest('/api/v1/auth/logout');
        $I->canSeeResponseCodeIs(403);
        $I->seeInSource('"code":"CSRF_INVALID"');

        $I->sendAjaxPostRequest('/api/v1/auth/password/reset');
        $I->canSeeResponseCodeIs(403);
        $I->seeInSource('"code":"CSRF_INVALID"');
    }
}
