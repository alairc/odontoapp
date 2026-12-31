<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

/** How a clinic paid (RN-ASS-053). */
enum PaymentMethod: string
{
    case Pix = 'pix';
    case BankTransfer = 'bank_transfer';
    case Boleto = 'boleto';
    case Card = 'card';
    case Cash = 'cash';
    case Other = 'other';
}
