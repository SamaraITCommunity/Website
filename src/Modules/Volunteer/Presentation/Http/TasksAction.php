<?php

declare(strict_types=1);

namespace App\Modules\Volunteer\Presentation\Http;

use App\Modules\Volunteer\Infrastructure\Tasks;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class TasksAction
{
    private const SLUG = '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/';

    public function __construct(private Tasks $tasks, private ApiResponse $responses, private CurrentRoute $route) {}

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $input = $request->getQueryParams();
        $filters = $this->filters($input);
        $limit = filter_var($input['limit'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            throw ApiProblem::validation(['limit' => ['Укажите целое число от 1 до 100.']]);
        }

        $scope = hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));
        $cursor = isset($input['cursor']) ? $this->cursor($input['cursor'], $scope) : null;
        $rows = $this->tasks->open($filters, $limit + 1, $cursor);
        $items = array_map(TaskView::card(...), array_slice($rows, 0, $limit));
        $last = $items[$limit - 1] ?? null;
        $next = count($rows) > $limit && $last !== null
            ? rtrim(strtr(base64_encode($scope . '|' . $last['deadlineAt'] . '|' . $last['id']), '+/', '-_'), '=')
            : null;

        return $this->responses->json(['items' => $items, 'nextCursor' => $next]);
    }

    public function detail(): ResponseInterface
    {
        $id = $this->route->getArgument('id') ?? '';
        if (strlen($id) <= 120 && preg_match(self::SLUG, $id) === 1) {
            $task = $this->tasks->find($id);
            if ($task !== null) {
                return $this->responses->json(TaskView::detail($task));
            }
        }

        throw new ApiProblem(404, 'NOT_FOUND', 'Волонтёрская задача не найдена.');
    }

    private function filters(array $input): array
    {
        if (isset($input['eventId'], $input['projectId'])) {
            throw ApiProblem::validation(['projectId' => ['Выберите одно событие или один проект.']]);
        }

        $filters = [];
        foreach (['eventId', 'projectId', 'skillId', 'deadlineFrom', 'deadlineTo'] as $name) {
            if (!isset($input[$name])) {
                continue;
            }
            $value = $input[$name];
            $valid = is_string($value) && match ($name) {
                'eventId' => preg_match('/\A[1-9][0-9]*\z/', $value) === 1
                    && filter_var($value, FILTER_VALIDATE_INT) !== false,
                'projectId', 'skillId' => strlen($value) <= 64 && preg_match(self::SLUG, $value) === 1,
                'deadlineFrom', 'deadlineTo' => preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts) === 1
                    && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]),
            };
            if (!$valid) {
                throw ApiProblem::validation([$name => ['Укажите корректное значение фильтра.']]);
            }
            $filters[$name] = $value;
        }
        if (isset($filters['deadlineFrom'], $filters['deadlineTo']) && $filters['deadlineFrom'] > $filters['deadlineTo']) {
            throw ApiProblem::validation(['deadlineTo' => ['Конец периода не может быть раньше начала.']]);
        }

        return $filters;
    }

    private function cursor(mixed $value, string $scope): array
    {
        if (is_string($value) && strlen($value) <= 320 && preg_match('/\A[a-zA-Z0-9_-]+\z/', $value) === 1) {
            $decoded = base64_decode(strtr($value, '-_', '+/'), true);
            if ($decoded !== false) {
                $parts = explode('|', $decoded);
                if (count($parts) === 3 && $parts[0] === $scope && strlen($parts[2]) <= 120
                    && preg_match(self::SLUG, $parts[2]) === 1 && !str_contains($parts[1], "\0")
                    && !str_starts_with($parts[1], '0000-') && str_ends_with($parts[1], '+00:00')) {
                    $format = 'Y-m-d\TH:i:s.uP';
                    $deadline = DateTimeImmutable::createFromFormat('!' . $format, $parts[1]);
                    if ($deadline !== false && $deadline->format($format) === $parts[1]) {
                        return [$parts[1], $parts[2]];
                    }
                }
            }
        }

        throw ApiProblem::validation(['cursor' => ['Курсор недействителен для выбранных фильтров.']]);
    }
}
