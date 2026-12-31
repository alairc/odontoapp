<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

/** Who receives the e-mails of the subscription: the titular, or the one invited. */
final readonly class BillingContact
{
    public function __construct(
        public string $clinicName,
        public string $name,
        public string $email,
    ) {}
}
