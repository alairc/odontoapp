<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Billing;

use OdontoApp\Subscriptions\Application\Port\BillingGateway;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructionsRepository;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;

/** v1 (RN-ASS-055): no charge anywhere; the clinic follows the text of the platform and an operator records the payment. */
final readonly class ManualBillingGateway implements BillingGateway
{
    /** While nobody wrote the instructions in the backoffice. */
    public const string WITHOUT_INSTRUCTIONS = 'Para receber os dados de pagamento, responda a este e-mail.';

    public function __construct(private PaymentInstructionsRepository $instructions) {}

    public function charge(Invoice $invoice): string
    {
        return $this->howToPay();
    }

    public function howToPay(): string
    {
        return $this->instructions->current()->text ?? self::WITHOUT_INSTRUCTIONS;
    }
}
