<?php

declare(strict_types=1);

namespace App\Modules\Profile\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use App\Shared\Media\MediaStorage;
use DateTimeImmutable;
use HttpSoft\Message\StreamFactory;
use PDO;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

final readonly class Avatars
{
    private const LINK_TTL = 900;

    public function __construct(private ConnectionFactory $factory, private MediaStorage $media) {}

    public function upload(int $account, string $webp): ?array
    {
        $id = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(32));
        $key = 'avatars/' . $id . '.webp';
        $view = $this->view($id, $secret);

        $db = $this->factory->create();
        $query = $db->prepare('INSERT INTO profile.avatar (id, account_id, access_key, storage_key)
            SELECT :id, id, :secret, :key FROM identity.account WHERE id = :account AND is_active FOR SHARE');
        $this->media->write($key, (new StreamFactory())->createStream($webp));
        try {
            $query->execute(['id' => $id, 'account' => $account, 'secret' => $secret, 'key' => $key]);
        } catch (Throwable $exception) {
            $this->media->remove($key);
            throw $exception;
        }
        if ($query->rowCount() === 0) {
            $this->media->remove($key);
            return null;
        }

        return $view;
    }

    public function view(string $id, string $secret): array
    {
        $frontend = getenv('FRONTEND_URL');
        if (!$frontend || filter_var($frontend, FILTER_VALIDATE_URL) === false
            || !in_array(parse_url($frontend, PHP_URL_SCHEME), ['http', 'https'], true)
            || parse_url($frontend, PHP_URL_QUERY) !== null || parse_url($frontend, PHP_URL_FRAGMENT) !== null
            || parse_url($frontend, PHP_URL_USER) !== null) {
            throw new RuntimeException('Set FRONTEND_URL for private media links.');
        }

        $expires = time() + self::LINK_TTL;
        return [
            'id' => $id,
            'url' => rtrim($frontend, '/') . '/api/v1/me/avatar/' . $id . '?' . http_build_query([
                'expires' => $expires, 'signature' => self::signature($id, $expires, $secret),
            ]),
            'expiresAt' => (new DateTimeImmutable('@' . $expires))->format(DATE_ATOM),
        ];
    }

    public function open(int $account, string $id, int $expires, string $signature): ?StreamInterface
    {
        if ($expires <= time()) {
            return null;
        }
        $query = $this->factory->create()->prepare('SELECT access_key, storage_key FROM profile.avatar
            WHERE account_id = :account AND id = :id AND (discard_after IS NULL OR discard_after > clock_timestamp())');
        $query->execute(['account' => $account, 'id' => $id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row === false || !hash_equals(self::signature($id, $expires, $row['access_key']), $signature)) {
            return null;
        }

        return $this->media->read($row['storage_key']);
    }

    public function prune(): int
    {
        $db = $this->factory->create();
        $db->beginTransaction();
        try {
            $rows = $db->query('SELECT v.id, v.storage_key FROM profile.avatar v
                WHERE v.discard_after <= clock_timestamp()
                  AND NOT EXISTS (SELECT 1 FROM profile.account_details a WHERE a.avatar_id = v.id AND a.account_id = v.account_id)
                ORDER BY v.discard_after, v.id LIMIT 100 FOR UPDATE OF v SKIP LOCKED')->fetchAll(PDO::FETCH_ASSOC);
            $delete = $db->prepare('DELETE FROM profile.avatar WHERE id = :id');
            foreach ($rows as $row) {
                $this->media->remove($row['storage_key']);
                $delete->execute(['id' => $row['id']]);
            }
            $db->commit();

            return count($rows);
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private static function signature(string $id, int $expires, string $secret): string
    {
        return hash_hmac('sha256', $id . '.' . $expires, $secret);
    }
}
