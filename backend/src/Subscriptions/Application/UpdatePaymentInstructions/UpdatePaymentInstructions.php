<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\UpdatePaymentInstructions;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructions;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructionsRepository;

/** Changes the instructions of payment of the next e-mails (RN-ASS-052, RN-BKO-029). */
#[RequiresOperator]
final readonly class UpdatePaymentInstructions
{
    public function __construct(
        private PaymentInstructionsRepository $instructions,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, PAYMENT_INSTRUCTIONS_REQUIRED or PAYMENT_INSTRUCTIONS_TOO_LONG
     */
    public function handle(string $text): void
    {
        $this->operators->operatorId();
        $this->instructions->save(new PaymentInstructions($text));
    }
}
