<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Yiisoft\Router\Group;
use Yiisoft\Router\Route;

final class OpenApiTest extends TestCase
{
    public function testSpecMatchesRegisteredApiRoutes(): void
    {
        $root = dirname(__DIR__, 2);
        $json = file_get_contents($root . '/docs/openapi.json');
        self::assertIsString($json);
        $spec = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $prefix = $spec['servers'][0]['url'];
        $routes = require $root . '/config/common/routes.php';

        $documented = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method) . ' ' . $path;
            }
        }

        $registered = [];
        foreach ($routes as $group) {
            if (!$group instanceof Group || $group->getData('prefix') !== $prefix) {
                continue;
            }
            foreach ($group->getData('routes') as $route) {
                self::assertInstanceOf(Route::class, $route);
                foreach ($route->getData('methods') as $method) {
                    $registered[] = $method . ' ' . $route->getData('pattern');
                }
            }
        }

        sort($registered);
        sort($documented);
        self::assertSame($registered, $documented);
    }
}
