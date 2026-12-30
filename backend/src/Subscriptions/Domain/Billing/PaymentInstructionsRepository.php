<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Billing;

/** The one text of the platform with the instructions of payment (RN-ASS-052). */
interface PaymentInstructionsRepository
{
    public function current(): ?PaymentInstructions;

    public function save(PaymentInstructions $instructions): void;
}
