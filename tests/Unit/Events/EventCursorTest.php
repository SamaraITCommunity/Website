<?php

declare(strict_types=1);

namespace App\Tests\Unit\Events;

use App\Modules\Events\Application\EventCursor;
use App\Modules\Events\Application\EventFilters;
use App\Modules\Events\Application\EventListFilters;
use Codeception\Test\Unit;

final class EventCursorTest extends Unit
{
    public function testCursorRetainsMicrosecondsAndCannotBeReusedWithOtherFilters(): void
    {
        $filters = new EventListFilters('upcoming', new EventFilters('meetup', organizer: 'sitc'), null, 2);
        $cursor = new EventCursor(123, '2027-02-20T08:00:00.123456+00:00');
        $encoded = $cursor->encode($filters->scope());

        self::assertEquals($cursor, EventCursor::decode($encoded, $filters));
        self::assertNull(EventCursor::decode(
            $encoded,
            new EventListFilters('upcoming', new EventFilters('meetup', organizer: 'partner'), null, 2),
        ));
        self::assertNull(EventCursor::decode('invalid?', $filters));
    }

    public function testUndatedCursorIsOnlyValidForUpcomingEvents(): void
    {
        $upcoming = new EventListFilters('upcoming', new EventFilters(), null, 20);
        $past = new EventListFilters('past', new EventFilters(), null, 20);
        $cursor = new EventCursor(123, null);

        self::assertEquals($cursor, EventCursor::decode($cursor->encode($upcoming->scope()), $upcoming));
        self::assertNull(EventCursor::decode($cursor->encode($past->scope()), $past));
    }
}
