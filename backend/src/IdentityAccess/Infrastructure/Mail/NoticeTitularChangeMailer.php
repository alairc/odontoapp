<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Mail;

use OdontoApp\IdentityAccess\Application\Port\TitularChangeMailer;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeNotice;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\EmailNotices;

/** One notice to each titular, old and new, recorded with the change and sent soon after (RN-BKO-025, T-102, RN-NOT-001). */
final readonly class NoticeTitularChangeMailer implements TitularChangeMailer
{
    public function __construct(private EmailNotices $notices) {}

    public function send(TitularChangeNotice $notice): void
    {
        $clinic = $notice->clinicName;
        $previous = $notice->previous;
        $next = $notice->next;

        $this->queue($notice, $previous, "Você deixou de ser titular da {$clinic}", <<<TEXT
            Olá, {$previous->name}.

            A pedido da conta, a equipe do OdontoApp transferiu a titularidade da {$clinic} para {$next->name}.
            Você continua com acesso, com as mesmas permissões de hoje.

            Se você não reconhece esta mudança, responda a este e-mail ou fale com o suporte do OdontoApp.
            TEXT);

        $this->queue($notice, $next, "Você agora é titular da {$clinic}", <<<TEXT
            Olá, {$next->name}.

            A pedido da conta, a equipe do OdontoApp transferiu para você a titularidade da {$clinic}.
            Como titular, você tem todas as permissões e decide as permissões dos outros usuários.

            Se você não reconhece esta mudança, responda a este e-mail ou fale com o suporte do OdontoApp.
            TEXT);
    }

    private function queue(TitularChangeNotice $notice, AccountMember $to, string $subject, string $text): void
    {
        $this->notices->queue(new EmailNotice(
            'identity.titular_changed',
            "titular-changed:{$notice->changeId->value}:{$to->userId->value}",
            $to->email,
            $to->name,
            $subject,
            $text,
        ));
    }
}
