<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;

/** How an installment is expected to be paid (RN-FIN-005); each one may differ from the plan's. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case CreditCard = 'credit_card';
    case DebitCard = 'debit_card';
    case Pix = 'pix';
    case Transfer = 'transfer';
    case Boleto = 'boleto';
    case Check = 'check';

    /**
     * @throws DomainException PAYMENT_METHOD_REQUIRED or PAYMENT_METHOD_INVALID
     */
    public static function fromInput(?string $value): self
    {
        if ($value === null) {
            throw DomainException::businessRule('PAYMENT_METHOD_REQUIRED', 'Escolha a forma de pagamento.');
        }

        return self::tryFrom($value) ?? throw DomainException::businessRule('PAYMENT_METHOD_INVALID', 'Escolha uma forma de pagamento da lista.');
    }
}
