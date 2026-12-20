<?php

declare(strict_types=1);

namespace App\Web;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class CsrfFailureHandler implements RequestHandlerInterface
{
    public function __construct(private ApiResponse $responses) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responses->json(['code' => 'CSRF_INVALID', 'message' => 'Обновите токен формы.'], 403);
    }
}
