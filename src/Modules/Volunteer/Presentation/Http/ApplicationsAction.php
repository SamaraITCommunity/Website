<?php

declare(strict_types=1);

namespace App\Modules\Volunteer\Presentation\Http;

use App\Modules\Events\Infrastructure\SpeakerApplications;
use App\Modules\Events\Presentation\Http\SpeakerApplicationView;
use App\Modules\Identity\Presentation\Http\CurrentAccount;
use App\Modules\Volunteer\Infrastructure\Applications;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use App\Web\JsonInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class ApplicationsAction
{
    public function __construct(
        private Applications $applications,
        private SpeakerApplications $speakerApplications,
        private CurrentAccount $accounts,
        private ApiResponse $responses,
        private CurrentRoute $route,
    ) {}

    public function submit(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->accounts->requirePermission();
        $id = $this->route->getArgument('id') ?? '';
        if (strlen($id) > 120 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $id) !== 1) {
            throw new ApiProblem(404, 'NOT_FOUND', 'Волонтёрская задача не найдена.');
        }
        $result = $this->applications->submit($id, (int) $account['id'], $this->input(JsonInput::read($request)));
        if (is_array($result)) {
            return $this->responses->json(self::view($result), 201);
        }

        throw match ($result) {
            'AUTH_REQUIRED' => new ApiProblem(401, $result, 'Войдите в аккаунт.'),
            'NOT_FOUND' => new ApiProblem(404, $result, 'Волонтёрская задача не найдена.'),
            'ALREADY_APPLIED' => new ApiProblem(409, $result, 'Вы уже подали заявку на эту задачу.'),
            'TASK_CLOSED' => new ApiProblem(409, $result, 'Приём заявок на эту задачу закрыт.'),
        };
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->accounts->requirePermission();
        $input = $request->getQueryParams();
        $type = $input['type'] ?? null;
        if (!in_array($type, ['volunteer', 'speaker'], true)) {
            throw ApiProblem::validation(['type' => ['Укажите volunteer или speaker.']]);
        }

        $limit = filter_var($input['limit'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            throw ApiProblem::validation(['limit' => ['Укажите целое число от 1 до 100.']]);
        }
        $cursorId = isset($input['cursor']) ? self::id($input['cursor'], $type) : null;
        if (isset($input['cursor']) && $cursorId === null) {
            throw ApiProblem::validation(['cursor' => ['Некорректный курсор.']]);
        }

        $source = $type === 'speaker' ? $this->speakerApplications : $this->applications;
        $rows = $source->list((int) $account['id'], $limit + 1, $cursorId);
        if ($rows === null) {
            throw ApiProblem::validation(['cursor' => ['Некорректный курсор.']]);
        }
        $view = $type === 'speaker' ? SpeakerApplicationView::application(...) : self::view(...);
        $items = array_map($view, array_slice($rows, 0, $limit));

        return $this->responses->json(['items' => $items, 'nextCursor' => count($rows) > $limit ? $items[$limit - 1]['id'] : null]);
    }

    public function withdraw(): ResponseInterface
    {
        $account = $this->accounts->requirePermission();
        $rawId = $this->route->getArgument('id');
        $speakerId = self::id($rawId, 'speaker');
        if ($speakerId !== null && $this->speakerApplications->belongsTo((int) $account['id'], $speakerId)) {
            throw new ApiProblem(409, 'APPLICATION_NOT_WITHDRAWABLE', 'Заявку спикера нельзя отозвать.');
        }
        $id = self::id($rawId, 'volunteer');
        $result = $id === null ? 'NOT_FOUND' : $this->applications->withdraw((int) $account['id'], $id);
        if (is_array($result)) {
            return $this->responses->json(self::view($result));
        }

        throw match ($result) {
            'NOT_FOUND' => new ApiProblem(404, $result, 'Заявка не найдена.'),
            'APPLICATION_NOT_WITHDRAWABLE' => new ApiProblem(409, $result, 'Заявку в текущем статусе нельзя отозвать.'),
        };
    }

    private function input(array $input): array
    {
        $data = $errors = [];
        foreach (['fullName' => 200, 'telegram' => 80, 'availability' => 2000, 'comment' => 4000] as $field => $limit) {
            $value = $input[$field] ?? ($field === 'comment' && !array_key_exists($field, $input) ? '' : null);
            $text = is_string($value) ? trim($value) : null;
            if ($text === null || str_contains($text, "\0") || mb_strlen($text) > $limit || ($field !== 'comment' && $text === '')) {
                $errors[$field] = ["Проверьте значение. Допускается до $limit символов."];
            } elseif ($field === 'telegram') {
                if (preg_match('~\A(?:@|https://t\.me/)([a-zA-Z0-9_]{5,32})/?\z~', $text, $match) !== 1) {
                    $errors[$field] = ['Укажите @username или ссылку https://t.me/username.'];
                } else {
                    $data[$field] = '@' . $match[1];
                }
            } else {
                $data[$field] = $text === '' ? null : $text;
            }
        }
        if ($errors !== []) {
            throw ApiProblem::validation($errors);
        }
        return $data;
    }

    private static function view(array $row): array
    {
        return [
            'id' => 'volunteer-' . $row['application_id'],
            'type' => 'volunteer',
            'title' => $row['task_title'],
            'status' => $row['status'],
            'submittedAt' => TaskView::date($row['submitted_at']),
            'updatedAt' => TaskView::date($row['updated_at']),
            'organizerContact' => $row['status'] === 'approved' ? TaskView::contact($row) : null,
            'task' => ['id' => $row['task_id'], 'title' => $row['task_title']],
            'event' => TaskView::event($row),
            'project' => TaskView::project($row),
        ];
    }

    private static function id(mixed $value, string $type): ?int
    {
        if (!is_string($value) || preg_match('/\A' . $type . '-([1-9][0-9]*)\z/', $value, $match) !== 1) {
            return null;
        }
        $id = filter_var($match[1], FILTER_VALIDATE_INT);
        return $id === false ? null : $id;
    }
}
