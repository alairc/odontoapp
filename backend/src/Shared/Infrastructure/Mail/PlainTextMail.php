<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Message;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

/**
 * Sends one plain-text e-mail and says whether the mail server took it
 * (RN-NOT-006, RN-NOT-007). A failure is logged by kind and exception class only: the
 * exception's message may carry the address, and the text may carry a secret.
 */
final readonly class PlainTextMail
{
    public function __construct(
        private Mailer $mailer,
        private LoggerInterface $log,
    ) {}

    public function send(string $kind, string $email, string $name, string $subject, string $text): bool
    {
        try {
            $this->mailer->send([], [], static function (Message $message) use ($email, $name, $subject, $text): void {
                $message->to($email, $name)->subject($subject)->text($text);
            });
        } catch (MailerException|MimeException $error) {
            $this->log->warning('mail.not_sent', ['kind' => $kind, 'error' => $error::class]);

            return false;
        }

        return true;
    }
}
