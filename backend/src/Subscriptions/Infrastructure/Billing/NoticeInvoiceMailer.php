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
        $amount = DocumentText::brl($invoice->amount()->cents);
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

    public function planVersionChanged(Subscription $subscription, string $planName, PlanVersion $version, DateTimeImmutable $newPriceFrom, BillingContact $to): void
    {
        $terms = $version->terms;
        $price = $terms->price->isZero()
            ? 'sem cobrança'
            : DocumentText::brl($terms->price->cents).($terms->period === BillingPeriod::Yearly ? ' por ano' : ' por mês');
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

    private static function limit(?int $limit): string
    {
        return $limit === null ? 'ilimitado' : number_format($limit, 0, ',', '.');
    }
}
