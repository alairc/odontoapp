<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Mail;

use OdontoApp\IdentityAccess\Application\Port\InvitationLetter;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularWelcome;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;

/**
 * Sends the invitation as plain text, right away (not queued): the token must not
 * sit in a queue payload. The link opens the SPA at /convite/{token} (ADR-0002 §1).
 */
final readonly class MailInvitationMailer implements InvitationMailer
{
    public function __construct(
        private PlainTextMail $mail,
        private string $appUrl,
    ) {}

    public function send(InvitationLetter $letter): bool
    {
        $link = rtrim($this->appUrl, '/').'/convite/'.$letter->token;
        // expiresAt comes from the clinic's Clock, so it is already in the clinic's time zone.
        $expires = $letter->expiresAt->format('d/m/Y \à\s H:i');

        if ($letter->welcome !== null) {
            return $this->mail->send('identity.welcome', $letter->email, $letter->name, "A conta da {$letter->clinicName} no OdontoApp foi aprovada", self::welcome($letter, $letter->welcome, $link, $expires));
        }

        $role = $letter->titular ? 'como titular da conta' : 'para a equipe';

        $text = <<<TEXT
            Olá, {$letter->name}.

            Você foi convidado(a) {$role} da {$letter->clinicName} no OdontoApp.

            Para criar sua senha e entrar, abra o link abaixo:
            {$link}

            O link vale até {$expires} (horário da clínica) e só pode ser usado uma vez.
            Se você não esperava este convite, ignore este e-mail.
            TEXT;

        return $this->mail->send('identity.invitation', $letter->email, $letter->name, "Convite para a {$letter->clinicName} no OdontoApp", $text);
    }

    /** RN-ASS-031: the approval, the link of the password and the end of the trial. */
    private static function welcome(InvitationLetter $letter, TitularWelcome $welcome, string $link, string $expires): string
    {
        $billing = match (true) {
            $welcome->trialEndsOn !== null => "O período de teste vai até {$welcome->trialEndsOn->format('d/m/Y')}. Não há cobrança durante o teste.",
            $welcome->firstInvoiceOn !== null => "Este CPF ou CNPJ já usou o período de teste. A primeira fatura sai em {$welcome->firstInvoiceOn->format('d/m/Y')}.",
            default => null,
        };

        return implode("\n", [
            "Olá, {$letter->name}.",
            '',
            "O cadastro da {$letter->clinicName} foi aprovado, e a conta no OdontoApp já está ativa.",
            ...($billing === null ? [] : ['', $billing]),
            '',
            'Para criar sua senha e entrar, abra o link abaixo:',
            $link,
            '',
            "O link vale até {$expires} (horário da clínica) e só pode ser usado uma vez.",
            'Se ele vencer, responda a este e-mail para receber outro.',
        ]);
    }
}
