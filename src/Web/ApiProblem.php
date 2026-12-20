<?php

declare(strict_types=1);

namespace App\Web;

use RuntimeException;

final class ApiProblem extends RuntimeException
{
    /** @param array<string, list<string>> $fields */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    /** @param array<string, list<string>> $fields */
    public static function validation(array $fields): self
    {
        return new self(422, 'VALIDATION_ERROR', 'Проверьте поля формы.', $fields);
    }
}
