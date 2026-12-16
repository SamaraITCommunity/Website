<?php

declare(strict_types=1);

namespace App\Modules\Events\Presentation\Http;

use App\Modules\Events\Application\CalendarMonth;
use App\Modules\Events\Application\EventCursor;
use App\Modules\Events\Application\EventFilters;
use App\Modules\Events\Application\EventListFilters;
use App\Modules\Events\Infrastructure\Events;
use App\Modules\Volunteer\Infrastructure\Tasks;
use App\Modules\Volunteer\Presentation\Http\TaskView;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class EventsAction
{
    public function __construct(
        private Events $events,
        private Tasks $tasks,
        private ApiResponse $responses,
        private CurrentRoute $route,
    ) {}

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $input = $request->getQueryParams();
        $filters = $this->filters($input);
        $cursor = null;
        if (array_key_exists('cursor', $input)) {
            $cursor = is_string($input['cursor']) ? EventCursor::decode($input['cursor'], $filters) : null;
            if ($cursor === null) {
                throw ApiProblem::validation(['cursor' => ['Курсор недействителен для выбранных фильтров.']]);
            }
        }

        $result = $this->events->list($filters, $cursor);
        $items = array_map(EventView::card(...), array_slice($result['rows'], 0, $filters->limit));
        $nextCursor = null;
        if (count($result['rows']) > $filters->limit) {
            $last = $items[$filters->limit - 1];
            $nextCursor = (new EventCursor((int) $last['id'], $last['startsAt']))->encode($filters->scope());
        }

        return $this->responses->json([
            'items' => $items,
            'nextCursor' => $nextCursor,
            'availableYears' => $result['availableYears'],
        ]);
    }

    public function detail(): ResponseInterface
    {
        $slug = $this->route->getArgument('slug') ?? '';
        if (strlen($slug) <= 120 && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) === 1) {
            $event = $this->events->findPublishedBySlug($slug);
            if ($event !== null) {
                $tasks = $this->tasks->open(['eventId' => (string) $event['id']], 100);
                return $this->responses->json(EventView::detail($event, array_map(TaskView::card(...), $tasks)));
            }
        }

        throw new ApiProblem(404, 'NOT_FOUND', 'Событие не найдено.');
    }

    public function calendar(ServerRequestInterface $request): ResponseInterface
    {
        $input = $request->getQueryParams();
        $month = CalendarMonth::parse($input['month'] ?? null);
        if ($month === null) {
            throw ApiProblem::validation(['month' => ['Укажите месяц в формате YYYY-MM.']]);
        }

        return $this->responses->json([
            'month' => $month->value,
            'timezone' => CalendarMonth::TIMEZONE,
            'items' => array_map(EventView::card(...), $this->events->calendar($month, $this->eventFilters($input))),
        ]);
    }

    private function filters(array $input): EventListFilters
    {
        $period = $this->option($input, 'period', ['upcoming', 'past']) ?? 'upcoming';
        $event = $this->eventFilters($input);
        $year = $this->integer($input, 'year', 1, 9999);
        if ($year !== null && $period !== 'past') {
            throw ApiProblem::validation(['year' => ['Год можно указывать только для архива.']]);
        }

        return new EventListFilters(
            $period,
            $event,
            $year,
            $this->integer($input, 'limit', 1, 100) ?? 20,
        );
    }

    private function eventFilters(array $input): EventFilters
    {
        $type = $input['type'] ?? null;
        if ($type !== null && (!is_string($type) || str_contains($type, "\0")
            || preg_match('/\S/u', $type) !== 1 || mb_strlen($type, 'UTF-8') > 64)) {
            throw ApiProblem::validation(['type' => ['Укажите корректный идентификатор типа события.']]);
        }

        return new EventFilters(
            $type,
            $this->option($input, 'format', array_keys(EventFilters::FORMATS)),
            $this->option($input, 'organizer', array_keys(EventFilters::ORGANIZERS)),
        );
    }

    private function option(array $input, string $key, array $values): ?string
    {
        $value = $input[$key] ?? null;
        if ($value !== null && !in_array($value, $values, true)) {
            throw ApiProblem::validation([$key => ['Допустимые значения: ' . implode(', ', $values) . '.']]);
        }

        return $value;
    }

    private function integer(array $input, string $key, int $min, int $max): ?int
    {
        if (!array_key_exists($key, $input)) {
            return null;
        }
        $value = $input[$key];
        $integer = is_string($value) && preg_match('/\A[0-9]+\z/', $value) === 1
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]])
            : false;
        if ($integer === false) {
            throw ApiProblem::validation([$key => ["Укажите целое число от $min до $max."]]);
        }

        return $integer;
    }
}
