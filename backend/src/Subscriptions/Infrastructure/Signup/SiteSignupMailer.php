<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Signup;

use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\PlatformEmailNotices;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;
use OdontoApp\Subscriptions\Application\Port\SignupMailer;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupToken;

/** The link goes out at once and is never stored (RN-NOT-002); the other two are notices without an account (ADR-0012 §9). */
final readonly class SiteSignupMailer implements SignupMailer
{
    public function __construct(
        private PlainTextMail $mail,
        private PlatformEmailNotices $notices,
        private string $siteUrl,
    ) {}

    public function confirmation(Signup $signup, SignupToken $token): bool
    {
        $name = $signup->titular()->name->value;
        // After the #, the browser keeps the secret out of the logs of the server.
        $link = rtrim($this->siteUrl, '/')."/cadastro/confirmar#{$signup->id()->value}.{$token->value}";
        $hours = Signup::LINK_HOURS;

        return $this->mail->send('subscriptions.signup_confirmation', $signup->titular()->email->value, $name, 'Confirme o seu e-mail para concluir o cadastro no OdontoApp', <<<TEXT
            Olá, {$name}.

            Recebemos o cadastro da {$signup->clinic()->tradeName} no OdontoApp. Para enviá-lo para análise, confirme o seu e-mail no link abaixo:
            {$link}

            O link vale {$hours} horas e só pode ser usado uma vez.
            Se você não fez este cadastro, ignore este e-mail.
            TEXT);
    }

    public function received(Signup $signup): void
    {
        $name = $signup->titular()->name->value;

        $this->notices->queue(new EmailNotice(
            'subscriptions.signup_received',
            "signup-received:{$signup->id()->value}",
            $signup->titular()->email->value,
            $name,
            'Cadastro recebido, em análise',
            <<<TEXT
            Olá, {$name}.

            O cadastro da {$signup->clinic()->tradeName} no OdontoApp foi recebido e está em análise.

            Quando ele for aprovado, você recebe outro e-mail com o link para criar a sua senha. Até lá, ainda não é possível entrar.
            TEXT,
        ));
    }

    public function refused(Signup $signup): void
    {
        $name = $signup->titular()->name->value;

        $this->notices->queue(new EmailNotice(
            'subscriptions.signup_refused',
            "signup-refused:{$signup->id()->value}",
            $signup->titular()->email->value,
            $name,
            'Sobre o seu cadastro no OdontoApp',
            <<<TEXT
            Olá, {$name}.

            O cadastro da {$signup->clinic()->tradeName} no OdontoApp não foi aprovado.

            Em caso de dúvida, responda a este e-mail. Se quiser, você pode fazer um novo cadastro.
            TEXT,
        ));
    }
}
