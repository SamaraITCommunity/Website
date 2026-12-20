<?php

declare(strict_types=1);

namespace App\Tests\Web;

use App\Tests\Support\WebTester;

final class VolunteerTasksCest
{
    public function guestCanReadTasks(WebTester $I): void
    {
        $I->amOnPage('/api/v1/volunteer/tasks');
        $I->canSeeResponseCodeIs(200);
        $I->seeInSource('"items":[');
        $I->seeInSource('"nextCursor":');

        $I->amOnPage('/api/v1/volunteer/tasks/unknown-task-for-web-test');
        $I->canSeeResponseCodeIs(404);
    }

    public function invalidFiltersAreRejected(WebTester $I): void
    {
        $I->amOnPage('/api/v1/volunteer/tasks?eventId=1&projectId=meetups');
        $I->canSeeResponseCodeIs(422);
        $I->seeInSource('"fields":{"projectId":');

        $I->amOnPage('/api/v1/volunteer/tasks?deadlineTo=2026-02-29');
        $I->canSeeResponseCodeIs(422);
        $I->seeInSource('"fields":{"deadlineTo":');
    }
}
