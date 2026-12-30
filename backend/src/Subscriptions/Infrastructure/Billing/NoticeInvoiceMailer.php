<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Billing;

use DateTimeImmutable;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\EmailNotices;
use OdontoApp\Shared\Domain\Document\DocumentText;
use OdontoApp\Subscriptions\Application\Port\BillingContact;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\Plan\PlanVersion;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;

/** The e-mails of the subscription as notices, sent soon after the transaction (RN-NOT-001). */
final readonly class NoticeInvoiceMailer implements InvoiceMailer
{
    public function __construct(private EmailNotices $notices) {}

    public function invoiceIssued(Invoice $invoice, BillingContact $to, string $howToPay): void
    {
        $amount = $this->amount($invoice);
        $due = $invoice->dueOn()->format('d/m/Y');

        $this->notices->queue(new EmailNotice(
            'subscriptions.invoice_issued',
            "invoice-issued:{$invoice->id()->value}",
            $to->email,
            $to->name,
            "Fatura nº {$invoice->number()} do OdontoApp: {$amount}, vence em {$due}",
            <<<TEXT
            Olá, {$to->name}.

            A fatura da {$to->clinicName} no OdontoApp está disponível.

            Fatura: nº {$invoice->number()}
            Plano: {$invoice->planName()}
            Período: {$invoice->periodStartsOn()->format('d/m/Y')} a {$invoice->periodEndsOn()->format('d/m/Y')}
            Valor: {$amount}
            Vencimento: {$due}

            Como pagar:
            {$howToPay}

            A nota fiscal é enviada separadamente. Esta fatura não é documento fiscal.
            TEXT,
        ));
    }

    public function invoiceOverdue(Invoice $invoice, BillingContact $to, string $howToPay): void
    {
        $due = $invoice->dueOn()->format('d/m/Y');
        $last = Invoice::lastDayOfGrace($invoice->dueOn())->format('d/m/Y');

        $this->notices->queue(new EmailNotice(
            'subscriptions.invoice_overdue',
            "invoice-overdue:{$invoice->id()->value}",
            $to->email,
            $to->name,
            "Fatura nº {$invoice->number()} do OdontoApp venceu em {$due}",
            <<<TEXT
            Olá, {$to->name}.

            A fatura nº {$invoice->number()} da {$to->clinicName}, de {$this->amount($invoice)}, venceu em {$due} e continua em aberto.

            Regularize até {$last} para evitar o bloqueio do acesso. Até lá, o OdontoApp funciona normalmente.

            Como pagar:
            {$howToPay}

            Se você já pagou, responda a este e-mail.
            TEXT,
        ));
    }

    public function accountBlocked(Subscription $subscription, DateTimeImmutable $on, array $blocking, BillingContact $to, string $howToPay): void
    {
        $this->notices->queue(new EmailNotice(
            'subscriptions.account_blocked',
            "account-blocked:{$subscription->id()->value}:{$on->format('Y-m-d')}",
            $to->email,
            $to->name,
            'Acesso ao OdontoApp bloqueado por fatura em atraso',
            implode("\n", [
                "Olá, {$to->name}.",
                '',
                "O acesso da {$to->clinicName} ao OdontoApp foi bloqueado por falta de pagamento.",
                '',
                'Em atraso:',
                ...array_map(fn (Invoice $invoice): string => "- Fatura nº {$invoice->number()}, {$this->amount($invoice)}, vencida em {$invoice->dueOn()->format('d/m/Y')}", $blocking),
                '',
                'Os dados da clínica estão guardados, e os links de anamnese já enviados aos pacientes continuam funcionando. O acesso volta assim que o pagamento for registrado.',
                '',
                'Como pagar:',
                $howToPay,
                '',
                'Se você já pagou, responda a este e-mail.',
            ]),
        ));
    }

    public function trialEnding(Subscription $subscription, int $notice, string $planName, PlanVersion $version, BillingContact $to): void
    {
        $endsOn = $subscription->trial()->endsOn;

        $this->notices->queue(new EmailNotice(
            'subscriptions.trial_ending',
            "trial-ending:{$subscription->id()->value}:{$endsOn->format('Y-m-d')}:{$notice}",
            $to->email,
            $to->name,
            "Seu teste do OdontoApp termina em {$endsOn->format('d/m/Y')}",
            <<<TEXT
            Olá, {$to->name}.

            O período de teste da {$to->clinicName} termina em {$endsOn->format('d/m/Y')}.

            A primeira fatura do plano {$planName}, de {$this->price($version)}, sai em {$subscription->firstCycleOn()->format('d/m/Y')}. Você não precisa fazer nada para continuar usando.

            Em caso de dúvida, responda a este e-mail.
            TEXT,
        ));
    }

    public function planVersionChanged(Subscription $subscription, string $planName, PlanVersion $version, DateTimeImmutable $newPriceFrom, BillingContact $to): void
    {
        $terms = $version->terms;
        $price = $terms->price->isZero() ? 'sem cobrança' : $this->price($version);
        $limits = $terms->limits;

        $this->notices->queue(new EmailNotice(
            'subscriptions.plan_version_changed',
            "plan-version-changed:{$subscription->id()->value}:{$version->number}",
            $to->email,
            $to->name,
            "Mudança no plano {$planName} do OdontoApp",
            implode("\n", [
                "Olá, {$to->name}.",
                '',
                "O plano {$planName}, da {$to->clinicName}, mudou.",
                '',
                'Limites, a partir de hoje:',
                '- Dentistas: '.self::limit($limits->professionals),
                '- Usuários: '.self::limit($limits->users),
                '- Armazenamento de exames: '.self::limit($limits->examStorageGb).($limits->examStorageGb === null ? '' : ' GB'),
                '',
                "Preço: {$price}, nas faturas emitidas a partir de {$newPriceFrom->format('d/m/Y')}. Até lá, vale o preço atual.",
                '',
                'Em caso de dúvida, responda a este e-mail.',
            ]),
        ));
    }

    private function amount(Invoice $invoice): string
    {
        return DocumentText::brl($invoice->amount()->cents);
    }

    private function price(PlanVersion $version): string
    {
        return DocumentText::brl($version->terms->price->cents).($version->terms->period === BillingPeriod::Yearly ? ' por ano' : ' por mês');
    }

    private static function limit(?int $limit): string
    {
        return $limit === null ? 'ilimitado' : number_format($limit, 0, ',', '.');
    }
}
