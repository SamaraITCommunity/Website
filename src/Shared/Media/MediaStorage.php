<?php

declare(strict_types=1);

namespace App\Shared\Media;

use Psr\Http\Message\StreamInterface;

interface MediaStorage
{
    public function write(string $key, StreamInterface $contents): void;

    public function read(string $key): ?StreamInterface;

    public function remove(string $key): void;
}
