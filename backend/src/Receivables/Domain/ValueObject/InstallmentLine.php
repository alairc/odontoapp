<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;

/** One installment of a schedule: value, due date and expected payment method (RN-FIN-003, RN-FIN-005). */
final readonly class InstallmentLine
{
    /**
     * @throws DomainException INSTALLMENT_AMOUNT_INVALID for a negative value
     */
    public function __construct(
        public Money $amount,
        public DateTimeImmutable $dueDate,
        public PaymentMethod $method,
    ) {
        if ($amount->isNegative()) {
            throw DomainException::businessRule('INSTALLMENT_AMOUNT_INVALID', 'O valor da parcela não pode ser negativo.');
        }
    }
}
