<?php

declare(strict_types=1);

namespace App\Modules\Events\Presentation\Http;

use App\Modules\Events\Infrastructure\SpeakerApplications;
use App\Modules\Identity\Presentation\Http\CurrentAccount;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use App\Web\JsonInput;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

final readonly class SpeakerApplicationsAction
{
    private const REQUIRED = ['fullName' => 200, 'city' => 200, 'phone' => 50, 'email' => 254, 'title' => 300, 'description' => 10000];
    private const OPTIONAL = ['telegram' => 80, 'bio' => 5000, 'company' => 300, 'position' => 300, 'photoUrl' => 2048];

    public function __construct(private SpeakerApplications $applications, private CurrentAccount $accounts, private ApiResponse $responses) {}

    public function targets(): ResponseInterface
    {
        return $this->responses->json(['events' => array_map(SpeakerApplicationView::target(...), $this->applications->targets())]);
    }

    public function submit(ServerRequestInterface $request): ResponseInterface
    {
        $account = $this->accounts->requirePermission();
        $input = JsonInput::read($request);
        $target = self::target($input['target'] ?? null);
        $application = $this->applications->submit((int) $account['id'], $target, self::fields($input));
        if ($application === null) {
            throw new ApiProblem(409, 'SPEAKER_CALL_CLOSED', 'Приём докладов на это событие закрыт.');
        }

        return $this->responses->json(SpeakerApplicationView::application($application), 201);
    }

    private static function target(mixed $value): ?int
    {
        if ($value instanceof stdClass) {
            $type = $value->type ?? null;
            if ($type === 'talk_bank' && !property_exists($value, 'eventId')) {
                return null;
            }
            $event = $value->eventId ?? null;
            if ($type === 'event' && is_string($event) && preg_match('/\A[1-9][0-9]*\z/', $event) === 1) {
                $id = filter_var($event, FILTER_VALIDATE_INT);
                if ($id !== false) {
                    return $id;
                }
            }
        }
        throw ApiProblem::validation(['target' => ['Выберите событие или банк докладов.']]);
    }

    private static function fields(array $input): array
    {
        $fields = $errors = [];
        foreach (self::REQUIRED + self::OPTIONAL as $field => $limit) {
            $value = array_key_exists($field, $input) ? $input[$field] : '';
            $text = is_string($value) ? trim($value) : null;
            if ($text === null || str_contains($text, "\0") || mb_strlen($text) > $limit || ($text === '' && isset(self::REQUIRED[$field]))) {
                $errors[$field] = ["Проверьте значение. Допускается до $limit символов."];
                continue;
            }
            $fields[$field] = $text === '' ? null : $text;
        }

        if (isset($fields['email']) && filter_var($fields['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = ['Укажите корректный email.'];
        }
        if (isset($fields['phone'])) {
            $phone = preg_replace('/[\s()-]+/', '', $fields['phone']);
            if (preg_match('/\A[78][0-9]{10}\z/', $phone) === 1) {
                $phone = '+7' . substr($phone, 1);
            }
            if (preg_match('/\A\+[1-9][0-9]{6,14}\z/', $phone) !== 1) {
                $errors['phone'] = ['Укажите телефон с кодом страны.'];
            }
            $fields['phone'] = $phone;
        }
        if (isset($fields['telegram'])) {
            if (preg_match('~\A(?:@|https://t\.me/)([a-zA-Z0-9_]{5,32})/?\z~', $fields['telegram'], $match) === 1) {
                $fields['telegram'] = '@' . $match[1];
            } else {
                $errors['telegram'] = ['Укажите @username или ссылку https://t.me/username.'];
            }
        }
        if (isset($fields['photoUrl']) && (!str_starts_with($fields['photoUrl'], 'https://')
            || filter_var($fields['photoUrl'], FILTER_VALIDATE_URL) === false
            || parse_url($fields['photoUrl'], PHP_URL_USER) !== null || parse_url($fields['photoUrl'], PHP_URL_PASS) !== null)) {
            $errors['photoUrl'] = ['Укажите HTTPS-ссылку на фото.'];
        }
        if ($errors !== []) {
            throw ApiProblem::validation($errors);
        }

        return $fields;
    }
}
