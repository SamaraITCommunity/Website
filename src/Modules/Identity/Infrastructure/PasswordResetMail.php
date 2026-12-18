<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use App\Shared\Mail\MailSettings;
use PDO;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Throwable;

final readonly class PasswordResetMail
{
    public function __construct(private ConnectionFactory $factory) {}

    /** @return array{sent: int, postponed: int} */
    public function deliver(TransportInterface $transport, MailSettings $settings): array
    {
        $db = $this->factory->create();
        $db->exec('UPDATE identity.password_reset SET delivery_token = NULL
            WHERE delivery_token IS NOT NULL AND expires_at <= now()');
        $sent = $postponed = 0;
        for ($count = 0; $count < 25; ++$count) {
            $db->beginTransaction();
            try {
                $row = $db->query('SELECT r.token_hash, r.delivery_token, a.email
                    FROM identity.password_reset r JOIN identity.account a ON a.id = r.account_id AND a.email = r.email
                    WHERE r.delivery_token IS NOT NULL AND r.consumed_at IS NULL AND r.expires_at > now()
                      AND r.deliver_after <= now() AND a.is_active AND a.email_verified_at IS NOT NULL
                    ORDER BY r.deliver_after, r.token_hash LIMIT 1 FOR UPDATE OF r SKIP LOCKED')->fetch(PDO::FETCH_ASSOC);
                if ($row === false) {
                    $db->commit();
                    break;
                }

                $link = rtrim($settings->frontendUrl, '/') . '/reset-password#token=' . $row['delivery_token'];
                $email = (new Email())->from($settings->sender)->to($row['email'])
                    ->subject('Смена пароля аккаунта SITC')
                    ->text("Чтобы установить новый пароль, откройте ссылку:\n$link\n\nСсылка действует 30 минут. Если вы ничего не запрашивали, проигнорируйте письмо.");
                try {
                    $transport->send($email);
                    $update = $db->prepare('UPDATE identity.password_reset SET delivery_token = NULL WHERE token_hash = :hash');
                    ++$sent;
                } catch (TransportExceptionInterface) {
                    $update = $db->prepare("UPDATE identity.password_reset SET deliver_after = now() + interval '5 minutes'
                        WHERE token_hash = :hash");
                    ++$postponed;
                }
                $update->execute(['hash' => $row['token_hash']]);
                $db->commit();
            } catch (Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $exception;
            }
        }

        return ['sent' => $sent, 'postponed' => $postponed];
    }
}
