<?php

declare(strict_types=1);

namespace App\Web;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class ApiResponse
{
    public function __construct(private ResponseFactoryInterface $responses) {}

    public function json(array $data, int $status = 200): ResponseInterface
    {
        $response = $this->responses->createResponse($status)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Content-Type', 'application/json');
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $response;
    }

    public function noContent(): ResponseInterface
    {
        return $this->responses->createResponse(204)->withHeader('Cache-Control', 'no-store');
    }

    public function problem(ApiProblem $problem): ResponseInterface
    {
        $data = ['code' => $problem->errorCode, 'message' => $problem->getMessage()];
        if ($problem->fields !== []) {
            $data['fields'] = $problem->fields;
        }
        $response = $this->json($data, $problem->status);

        return $problem->status === 429 ? $response->withHeader('Retry-After', '900') : $response;
    }
}
