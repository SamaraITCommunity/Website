<?php

declare(strict_types=1);

namespace App\Web;

use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

final class JsonInput
{
    public static function read(ServerRequestInterface $request): array
    {
        $contentType = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'), 2)[0]));
        if ($contentType === 'application/json') {
            try {
                $body = json_decode((string) $request->getBody(), false, 32, JSON_THROW_ON_ERROR);
                if ($body instanceof stdClass) {
                    return (array) $body;
                }
            } catch (JsonException) {
                // Both malformed JSON and JSON values other than an object are invalid requests.
            }
        }

        throw new ApiProblem(400, 'BAD_REQUEST', 'Ожидается JSON-объект.');
    }
}
