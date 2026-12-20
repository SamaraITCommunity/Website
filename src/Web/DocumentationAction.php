<?php

declare(strict_types=1);

namespace App\Web;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

final readonly class DocumentationAction
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {}

    public function index(): ResponseInterface
    {
        return $this->file('swagger.html', 'text/html; charset=utf-8')->withHeader(
            'Content-Security-Policy',
            "default-src 'none'; script-src 'self' https://cdn.jsdelivr.net; "
            . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; font-src https://cdn.jsdelivr.net; "
            . "img-src 'self' data:; connect-src 'self'; "
            . "base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
        );
    }

    public function specification(): ResponseInterface
    {
        return $this->file('openapi.json', 'application/json');
    }

    public function script(): ResponseInterface
    {
        return $this->file('swagger.js', 'text/javascript; charset=utf-8');
    }

    public function stylesheet(): ResponseInterface
    {
        return $this->file('swagger-brand.css', 'text/css; charset=utf-8');
    }

    public function wordmark(): ResponseInterface
    {
        return $this->file('swagger-wordmark.svg', 'image/svg+xml');
    }

    private function file(string $name, string $type): ResponseInterface
    {
        $body = $this->streams->createStreamFromFile(dirname(__DIR__, 2) . '/docs/' . $name);

        return $this->responses->createResponse(200)
            ->withHeader('Content-Type', $type)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withBody($body);
    }
}
