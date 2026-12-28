<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Throwable;

/** Bind a private, non-logging transport without listeners, retries or global address overrides. */
final readonly class Transactional
{
    public function __construct(private TransportInterface $transport, private string $from) {}

    public function send(#[\SensitiveParameter] string $recipient, #[\SensitiveParameter] string $subject, #[\SensitiveParameter] string $plainText): bool
    {
        try {
            $message = (new Email)->from(Rules::address($this->from))->to(Rules::address($recipient))->subject($subject)->text($plainText);

            return $this->transport->send($message) !== null;
        } catch (Throwable) {
            return false;
        }
    }
}
