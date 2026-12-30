<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Mail;

use OdontoApp\IdentityAccess\Application\Port\PasswordResetLetter;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetMailer;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;

/** The e-mail with the password reset link (RN-IAM-035), as plain text. */
final readonly class MailPasswordResetMailer implements PasswordResetMailer
{
    public function __construct(
        private PlainTextMail $mail,
        private string $appUrl,
    ) {}

    public function send(PasswordResetLetter $letter): void
    {
        $link = rtrim($this->appUrl, '/').'/redefinir-senha/'.$letter->token;
        // expiresAt comes from the clinic's Clock, so it is already in the clinic's time zone.
        $expires = $letter->expiresAt->format('d/m/Y \à\s H:i');

        $text = <<<TEXT
            Olá, {$letter->name}.

            Recebemos um pedido para criar uma nova senha do seu acesso à {$letter->clinicName} no OdontoApp.

            Para criar a nova senha, abra o link abaixo:
            {$link}

            O link vale até {$expires} (horário da clínica) e só pode ser usado uma vez.
            Ao criar a nova senha, você sai de todos os aparelhos em que estava conectado(a).
            Se você não pediu, ignore este e-mail: sua senha continua a mesma.
            TEXT;

        $this->mail->send('identity.password_reset', $letter->email, $letter->name, 'Nova senha do OdontoApp', $text);
    }
}
