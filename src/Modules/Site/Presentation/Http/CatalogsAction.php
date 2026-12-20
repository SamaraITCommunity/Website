<?php

declare(strict_types=1);

namespace App\Modules\Site\Presentation\Http;

use App\Modules\Events\Application\EventFilters;
use App\Modules\Events\Infrastructure\Events;
use App\Modules\Profile\Infrastructure\AccountProfiles;
use App\Modules\Volunteer\Infrastructure\Tasks;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class CatalogsAction
{
    private const NAMES = ['eventTypes', 'eventFormats', 'organizers', 'skills', 'professions', 'volunteerTargets'];

    public function __construct(private Events $events, private Tasks $tasks, private AccountProfiles $profiles, private ApiResponse $responses) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $catalogs = [];
        foreach ($this->names($request->getQueryParams()['include'] ?? null) as $name) {
            $catalogs[$name] = match ($name) {
                'eventTypes' => $this->events->types(),
                'eventFormats' => self::options(EventFilters::FORMATS),
                'organizers' => self::options(EventFilters::ORGANIZERS),
                'skills' => $this->tasks->skills(),
                'volunteerTargets' => $this->tasks->targets(),
                'professions' => $this->profiles->professions(),
            };
        }

        return $this->responses->json($catalogs);
    }

    /** @return list<string> */
    private function names(mixed $include): array
    {
        if ($include === null) {
            return self::NAMES;
        }
        if (is_string($include)) {
            $names = array_map(trim(...), explode(',', $include));
            if (array_diff($names, self::NAMES) === []) {
                return array_values(array_unique($names));
            }
        }

        throw ApiProblem::validation(['include' => ['Укажите справочники через запятую. Допустимые значения: ' . implode(', ', self::NAMES) . '.']]);
    }

    /** @param array<string, string> $labels */
    private static function options(array $labels): array
    {
        return array_map(static fn(string $id, string $label): array => ['id' => $id, 'label' => $label], array_keys($labels), array_values($labels));
    }
}
