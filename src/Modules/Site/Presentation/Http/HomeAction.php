<?php

declare(strict_types=1);

namespace App\Modules\Site\Presentation\Http;

use App\Modules\Events\Infrastructure\Events;
use App\Modules\Events\Presentation\Http\EventView;
use App\Modules\Volunteer\Infrastructure\Tasks;
use App\Modules\Volunteer\Presentation\Http\TaskView;
use App\Web\ApiResponse;
use Psr\Http\Message\ResponseInterface;

final readonly class HomeAction
{
    private const PROJECTS = [
        [
            'id' => 'sitconf',
            'title' => 'SITConf',
            'summary' => 'Городская IT-конференция.',
            'logo' => null,
            'destination' => ['type' => 'internal', 'path' => '/sitconf'],
        ],
        [
            'id' => 'meetups',
            'title' => 'Митапы SITC',
            'summary' => 'Локальные встречи и разборы рабочих кейсов.',
            'logo' => null,
            'destination' => ['type' => 'internal', 'path' => '/events'],
        ],
        [
            'id' => 'materials',
            'title' => 'Материалы встреч',
            'summary' => 'Записи и слайды прошедших событий.',
            'logo' => null,
            'destination' => ['type' => 'internal', 'path' => '/events?period=past'],
        ],
    ];

    public function __construct(private Events $events, private Tasks $tasks, private ApiResponse $responses) {}

    public function __invoke(): ResponseInterface
    {
        $events = $this->events->home();

        return $this->responses->json([
            'heroEvent' => $events['hero'] === null ? null : EventView::card($events['hero']),
            'upcomingEvents' => array_map(EventView::card(...), $events['upcoming']),
            'openVolunteerTasks' => array_map(TaskView::card(...), $this->tasks->open([], 3)),
            'projects' => self::PROJECTS,
        ]);
    }
}
