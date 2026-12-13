<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use PDO;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Throwable;

final readonly class VerificationMail
{
    public function __construct(private ConnectionFactory $factory) {}

    /** @return array{sent: int, postponed: int} */
    public function deliver(TransportInterface $transport, string $sender, string $frontendUrl): array
    {
        $db = $this->factory->create();
        $db->exec('UPDATE identity.email_verification SET delivery_token = NULL
                   WHERE delivery_token IS NOT NULL AND expires_at <= now()');
        $sent = 0;
        $postponed = 0;
        for ($count = 0; $count < 25; ++$count) {
            $db->beginTransaction();
            try {
                $delivery = $db->query(
                    'SELECT v.token_hash, v.delivery_token, a.email
                     FROM identity.email_verification AS v JOIN identity.account AS a ON a.id = v.account_id
                     WHERE v.delivery_token IS NOT NULL AND v.consumed_at IS NULL
                       AND v.deliver_after <= now() AND v.expires_at > now() AND a.is_active
                     ORDER BY v.deliver_after LIMIT 1 FOR UPDATE OF v SKIP LOCKED',
                )->fetch(PDO::FETCH_ASSOC);
                if ($delivery === false) {
                    $db->commit();
                    break;
                }

                $link = rtrim($frontendUrl, '/') . '/verify-email?token=' . $delivery['delivery_token'];
                $mail = (new Email())
                    ->from($sender)
                    ->to($delivery['email'])
                    ->subject('Подтвердите адрес для аккаунта SITC')
                    ->text("Подтвердите регистрацию по ссылке:\n$link\n\nСсылка действует 24 часа.");

                try {
                    $transport->send($mail);
                    $update = $db->prepare('UPDATE identity.email_verification SET delivery_token = NULL WHERE token_hash = :hash');
                    ++$sent;
                } catch (TransportExceptionInterface) {
                    $update = $db->prepare(
                        "UPDATE identity.email_verification SET deliver_after = now() + interval '5 minutes'
                         WHERE token_hash = :hash",
                    );
                    ++$postponed;
                }
                $update->execute(['hash' => $delivery['token_hash']]);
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
