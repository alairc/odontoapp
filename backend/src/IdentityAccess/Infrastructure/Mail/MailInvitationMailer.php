<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Message;
use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;

/**
 * Sends the invitation as plain text, right away (not queued): the token must not
 * sit in a queue payload. The link opens the SPA at /convite/{token} (ADR-0002 §1).
 */
final readonly class MailInvitationMailer implements InvitationMailer
{
    public function __construct(
        private Mailer $mailer,
        private string $appUrl,
    ) {}

    public function send(InvitationLetter $letter): void
    {
        $link = rtrim($this->appUrl, '/').'/convite/'.$letter->token;
        // expiresAt comes from the clinic's Clock, so it is already in the clinic's time zone.
        $expires = $letter->expiresAt->format('d/m/Y \à\s H:i');
        $role = $letter->titular ? 'como titular da conta' : 'para a equipe';

        $text = <<<TEXT
            Olá, {$letter->name}.

            Você foi convidado(a) {$role} da {$letter->clinicName} no OdontoApp.

            Para criar sua senha e entrar, abra o link abaixo:
            {$link}

            O link vale até {$expires} (horário da clínica) e só pode ser usado uma vez.
            Se você não esperava este convite, ignore este e-mail.
            TEXT;

        $this->mailer->send([], [], static function (Message $message) use ($letter, $text): void {
            $message->to($letter->email, $letter->name)
                ->subject("Convite para a {$letter->clinicName} no OdontoApp")
                ->text($text);
        });
    }
}
