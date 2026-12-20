<?php

declare(strict_types=1);

namespace App\Modules\Applications\Infrastructure;

use App\Shared\Database\ConnectionFactory;
use App\Shared\Mail\MailSettings;
use PDO;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Throwable;

final readonly class DecisionMail
{
    public function __construct(private ConnectionFactory $factory) {}

    /** @return array{sent: int, postponed: int} */
    public function deliver(TransportInterface $transport, MailSettings $settings): array
    {
        $db = $this->factory->create();
        $sent = $postponed = 0;
        for ($count = 0; $count < 25; ++$count) {
            $db->beginTransaction();
            try {
                $row = $db->query('SELECT m.id, m.application_type, m.application_title, m.decision, a.email
                    FROM identity.application_decision_mail m JOIN identity.account a ON a.id = m.account_id
                    WHERE m.sent_at IS NULL AND m.deliver_after <= now() AND a.is_active AND a.email_verified_at IS NOT NULL
                    ORDER BY m.deliver_after, m.id LIMIT 1 FOR UPDATE OF m SKIP LOCKED')->fetch(PDO::FETCH_ASSOC);
                if ($row === false) {
                    $db->commit();
                    break;
                }

                $mail = $this->message($settings, $row);
                try {
                    $transport->send($mail);
                    $update = $db->prepare('UPDATE identity.application_decision_mail SET sent_at = clock_timestamp() WHERE id = :id');
                    ++$sent;
                } catch (TransportExceptionInterface) {
                    $update = $db->prepare("UPDATE identity.application_decision_mail
                        SET deliver_after = clock_timestamp() + interval '5 minutes' WHERE id = :id");
                    ++$postponed;
                }
                $update->execute(['id' => $row['id']]);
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

    private function message(MailSettings $settings, array $row): Email
    {
        $status = $row['decision'] === 'approved' ? 'одобрена' : 'отклонена';
        $link = rtrim($settings->frontendUrl, '/') . '/profile/applications?type=' . $row['application_type'];
        $mail = (new Email())->from($settings->sender)->to($row['email'])
            ->subject('Решение по заявке SITC')
            ->text("Ваша заявка «{$row['application_title']}» $status.\n\nМои заявки: $link");
        $domain = substr(strrchr($settings->sender, '@'), 1);
        $mail->getHeaders()->addIdHeader('Message-ID', 'sitc-application-decision-' . $row['id'] . '@' . $domain);

        return $mail;
    }
}
