<?php

declare(strict_types=1);

namespace App\Modules\Site\Presentation\Http;

use App\Web\ApiResponse;
use Psr\Http\Message\ResponseInterface;

final readonly class AboutAction
{
    private const TELEGRAM = 'https://t.me/samara_it';

    public function __construct(private ApiResponse $responses) {}

    public function __invoke(): ResponseInterface
    {
        return $this->responses->json([
            'title' => 'IT-сообщество Самары',
            'intro' => 'Помогаем местным IT-специалистам знакомиться, делиться опытом и делать события вместе.',
            'mission' => [
                'id' => 'mission',
                'title' => 'Делаем обмен опытом доступным',
                'body' => 'Объединяем местных IT-специалистов. Наши принципы — практическая польза, взаимное уважение и открытые встречи.',
                'links' => [],
            ],
            'history' => [],
            'team' => [],
            'participation' => [
                self::participation('Прийти на событие', 'Выберите ближайшую встречу.', 'Открыть события', '/events'),
                self::participation('Стать спикером', 'Предложите доклад о рабочем кейсе.', 'Стать спикером', '/speaker/apply'),
                self::participation('Стать волонтёром', 'Помогите провести встречу.', 'Открытые задачи', '/volunteer'),
                self::participation('Стать партнёром', 'Предложите площадку, тему или формат сотрудничества.', 'Связаться с командой', '/about#contacts'),
            ],
            'partners' => [],
            'contacts' => [[
                'name' => null,
                'role' => 'Организация событий, партнёрства и вопросы сообщества.',
                'email' => null,
                'telegram' => self::TELEGRAM,
            ]],
            'links' => [
                ['label' => 'Telegram', 'destination' => ['type' => 'external', 'url' => self::TELEGRAM]],
                ['label' => 'Code of Conduct', 'destination' => ['type' => 'internal', 'path' => '/code-of-conduct']],
            ],
        ]);
    }

    private static function participation(string $title, string $description, string $label, string $path): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'action' => ['label' => $label, 'destination' => ['type' => 'internal', 'path' => $path]],
        ];
    }
}
