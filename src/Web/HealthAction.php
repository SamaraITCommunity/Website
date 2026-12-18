<?php

declare(strict_types=1);

namespace App\Web;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;

final readonly class HealthAction
{
    public function __construct(private ResponseFactoryInterface $responses) {}

    public function __invoke(): ResponseInterface
    {
        $response = $this->responses->createResponse(Status::OK)
            ->withHeader('Content-Type', 'application/json');
        $response->getBody()->write('{"status":"ok"}');

        return $response;
    }
}
