<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Invoices;

use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;

/** How the backoffice screens show an invoice: states and ways of payment in pt-BR. */
final class InvoiceView
{
    public const array STATES = [
        InvoiceRecord::OPEN => 'Aberta',
        InvoiceRecord::IN_GRACE => 'Vencida, em carência',
        InvoiceRecord::DELINQUENT => 'Inadimplente',
        InvoiceRecord::PAID => 'Paga',
        InvoiceRecord::CANCELLED => 'Cancelada',
    ];

    public const array METHODS = [
        'pix' => 'PIX',
        'bank_transfer' => 'Transferência bancária',
        'boleto' => 'Boleto',
        'card' => 'Cartão',
        'cash' => 'Dinheiro',
        'other' => 'Outra',
    ];

    public static function state(string $state): string
    {
        return self::STATES[$state] ?? $state;
    }

    public static function color(string $state): string
    {
        return match ($state) {
            InvoiceRecord::PAID => 'success',
            InvoiceRecord::OPEN => 'info',
            InvoiceRecord::IN_GRACE => 'warning',
            InvoiceRecord::DELINQUENT => 'danger',
            default => 'gray',
        };
    }

    public static function method(?string $method): string
    {
        return self::METHODS[$method ?? ''] ?? (string) $method;
    }

    public static function period(InvoiceRecord $invoice): string
    {
        return $invoice->periodStartsOn->format('d/m/Y').' a '.$invoice->periodEndsOn->format('d/m/Y');
    }

    /** What the operator reads before taking back a payment (RN-ASS-054). */
    public static function reversalWarning(InvoiceRecord $invoice): string
    {
        $until = $invoice->graceEndsOn->format('d/m/Y');

        return $invoice->graceIsOver
            ? "Atenção: a carência desta fatura terminou em {$until}. Ao estornar, a conta volta a ficar inadimplente na hora."
            : 'A fatura volta a ficar em aberto, com o vencimento original de '.$invoice->dueOn->format('d/m/Y').". A carência vai até {$until}.";
    }
}
