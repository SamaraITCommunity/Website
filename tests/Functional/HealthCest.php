<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FunctionalTester;
use HttpSoft\Message\ServerRequest;

use function PHPUnit\Framework\assertSame;

final class HealthCest
{
    public function base(FunctionalTester $tester): void
    {
        $response = $tester->sendRequest(
            new ServerRequest(uri: '/api/v1/health'),
        );

        assertSame(200, $response->getStatusCode());
        assertSame('application/json', $response->getHeaderLine('Content-Type'));
        assertSame('{"status":"ok"}', $response->getBody()->getContents());
    }
}
