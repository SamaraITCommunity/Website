<?php

declare(strict_types=1);

namespace App\Modules\Profile\Presentation\Http;

use App\Modules\Identity\Infrastructure\Accounts;
use App\Modules\Identity\Presentation\Http\CurrentAccount;
use App\Modules\Profile\Infrastructure\Avatars;
use App\Web\ApiProblem;
use App\Web\ApiResponse;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Yiisoft\Router\CurrentRoute;

final readonly class AvatarAction
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MAX_PIXELS = 16_800_000;
    private const MAX_EDGE = 1024;

    public function __construct(
        private CurrentAccount $accounts,
        private Accounts $limits,
        private Avatars $avatars,
        private ApiResponse $api,
        private ResponseFactoryInterface $responses,
        private CurrentRoute $route,
    ) {}

    public function upload(ServerRequestInterface $request): ResponseInterface
    {
        $owner = (int) $this->accounts->requirePermission()['id'];
        if (!$this->limits->allowAttempt('avatar-upload:account', (string) $owner, 12)) {
            throw new ApiProblem(429, 'RATE_LIMITED', 'Слишком много загрузок. Попробуйте через 15 минут.');
        }
        $file = $request->getUploadedFiles()['file'] ?? null;
        if (!$file instanceof UploadedFileInterface) {
            throw self::invalidImage();
        }
        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file->getSize() > self::MAX_BYTES) {
            throw self::tooLarge();
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw self::invalidImage();
        }
        $image = $file->getStream()->read(self::MAX_BYTES + 1);
        if (strlen($image) > self::MAX_BYTES) {
            throw self::tooLarge();
        }

        $avatar = $this->avatars->upload($owner, self::webp($image));
        if ($avatar === null) {
            throw new ApiProblem(401, 'AUTH_REQUIRED', 'Войдите в аккаунт.');
        }
        return $this->api->json($avatar, 201);
    }

    public function image(ServerRequestInterface $request): ResponseInterface
    {
        $owner = (int) $this->accounts->requirePermission()['id'];
        $id = $this->route->getArgument('id') ?? '';
        $input = $request->getQueryParams();
        $expires = filter_var($input['expires'] ?? null, FILTER_VALIDATE_INT);
        $signature = $input['signature'] ?? null;
        if ($expires === false || !is_string($signature) || preg_match('/\A[0-9a-f]{64}\z/', $signature) !== 1
            || preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1
            || ($file = $this->avatars->open($owner, $id, $expires, $signature)) === null) {
            throw new ApiProblem(404, 'NOT_FOUND', 'Аватар недоступен.');
        }

        return $this->responses->createResponse(200)->withBody($file)
            ->withHeader('Content-Type', 'image/webp')->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff')->withHeader('Cross-Origin-Resource-Policy', 'same-origin');
    }

    private static function webp(string $bytes): string
    {
        $type = match (true) {
            str_starts_with($bytes, "\xff\xd8\xff") => IMAGETYPE_JPEG,
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => IMAGETYPE_PNG,
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => IMAGETYPE_WEBP,
            default => throw new ApiProblem(415, 'UNSUPPORTED_MEDIA_TYPE', 'Выберите изображение JPEG, PNG или WebP.'),
        };
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[2] !== $type || $size[0] < 1 || $size[1] < 1
            || $size[0] > 8192 || $size[1] > 8192 || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw self::invalidImage();
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw self::invalidImage();
        }
        if (max($size[0], $size[1]) > self::MAX_EDGE) {
            $scale = self::MAX_EDGE / max($size[0], $size[1]);
            $image = imagescale($image, max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale)));
            if ($image === false) {
                throw self::invalidImage();
            }
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagesavealpha($image, true);
        ob_start();
        try {
            $written = imagewebp($image, null, 85);
            $output = ob_get_contents();
            if (!$written || !is_string($output) || $output === '') {
                throw self::invalidImage();
            }
            return $output;
        } finally {
            ob_end_clean();
        }
    }

    private static function invalidImage(): ApiProblem
    {
        return new ApiProblem(422, 'INVALID_IMAGE', 'Не удалось прочитать изображение.');
    }

    private static function tooLarge(): ApiProblem
    {
        return new ApiProblem(413, 'FILE_TOO_LARGE', 'Размер файла не должен превышать 5 МБ.');
    }
}
