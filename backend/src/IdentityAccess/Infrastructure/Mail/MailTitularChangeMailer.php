<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Mail;

use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Message;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeMailer;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeNotice;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;

/** One plain-text e-mail to each titular, old and new, right away (RN-BKO-025, T-102). */
final readonly class MailTitularChangeMailer implements TitularChangeMailer
{
    public function __construct(private Mailer $mailer) {}

    public function send(TitularChangeNotice $notice): void
    {
        $clinic = $notice->clinicName;
        $previous = $notice->previous;
        $next = $notice->next;

        $this->mail($previous, "Você deixou de ser titular da {$clinic}", <<<TEXT
            Olá, {$previous->name}.

            A pedido da conta, a equipe do OdontoApp transferiu a titularidade da {$clinic} para {$next->name}.
            Você continua com acesso, com as mesmas permissões de hoje.

            Se você não reconhece esta mudança, responda a este e-mail ou fale com o suporte do OdontoApp.
            TEXT);

        $this->mail($next, "Você agora é titular da {$clinic}", <<<TEXT
            Olá, {$next->name}.

            A pedido da conta, a equipe do OdontoApp transferiu para você a titularidade da {$clinic}.
            Como titular, você tem todas as permissões e decide as permissões dos outros usuários.

            Se você não reconhece esta mudança, responda a este e-mail ou fale com o suporte do OdontoApp.
            TEXT);
    }

    private function mail(AccountMember $to, string $subject, string $text): void
    {
        $this->mailer->send([], [], static function (Message $message) use ($to, $subject, $text): void {
            $message->to($to->email, $to->name)->subject($subject)->text($text);
        });
    }
}
