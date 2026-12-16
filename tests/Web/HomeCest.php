<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class HomeCest
{
    public function guestCanReadHome(WebTester $I): void
    {
        $I->amOnPage('/api/v1/home');
        $I->canSeeResponseCodeIs(200);
        $I->seeInSource('"heroEvent":');
        $I->seeInSource('"upcomingEvents":[');
        $I->seeInSource('"openVolunteerTasks":[]');
        $I->seeInSource('"projects":[{"id":"sitconf"');
    }
}
