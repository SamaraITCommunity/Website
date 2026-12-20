<?php

declare(strict_types=1);

namespace App\Shared\Media;

use HttpSoft\Message\Stream;
use InvalidArgumentException;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

final class LocalMediaStorage implements MediaStorage
{
    public function write(string $key, StreamInterface $contents): void
    {
        $path = $this->path($key);
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the media directory.');
        }
        $temporary = tempnam($directory, 'upload-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create the temporary media file.');
        }
        try {
            if (dirname($temporary) !== $directory) {
                throw new RuntimeException('Temporary media file was created outside the storage directory.');
            }
            $handle = fopen($temporary, 'wb');
            if ($handle === false) {
                throw new RuntimeException('Unable to open the temporary media file.');
            }
            try {
                while (!$contents->eof()) {
                    $chunk = $contents->read(65536);
                    if ($chunk === '' && !$contents->eof()) {
                        throw new RuntimeException('Unable to read the media stream.');
                    }
                    if ($chunk !== '' && fwrite($handle, $chunk) !== strlen($chunk)) {
                        throw new RuntimeException('Unable to write the media file.');
                    }
                }
                if (!fflush($handle)) {
                    throw new RuntimeException('Unable to flush the media file.');
                }
            } finally {
                fclose($handle);
            }
            if (!rename($temporary, $path)) {
                throw new RuntimeException('Unable to store the media file.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function read(string $key): ?StreamInterface
    {
        $handle = @fopen($this->path($key), 'rb');
        return $handle === false ? null : new Stream($handle);
    }

    public function remove(string $key): void
    {
        $path = $this->path($key);
        if (is_file($path) && !@unlink($path) && is_file($path)) {
            throw new RuntimeException('Unable to remove the media file.');
        }
    }

    private function path(string $key): string
    {
        if (preg_match('~\A[a-z0-9][a-z0-9._-]*(?:/[a-z0-9][a-z0-9._-]*)*\z~', $key) !== 1) {
            throw new InvalidArgumentException('Invalid storage key.');
        }
        $root = getenv('MEDIA_STORAGE_PATH') ?: dirname(__DIR__, 3) . '/runtime/media';
        return rtrim($root, '/') . '/' . $key;
    }
}
