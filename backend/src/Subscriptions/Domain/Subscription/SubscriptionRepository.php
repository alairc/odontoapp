<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Subscription;

use OdontoApp\Shared\Domain\Error\DomainException;

interface SubscriptionRepository
{
    /**
     * The subscription of the current clinic.
     *
     * @throws DomainException SUBSCRIPTION_NOT_FOUND
     */
    public function get(): Subscription;

    /**
     * @throws DomainException SUBSCRIPTION_ALREADY_EXISTS or VERSION_CONFLICT
     */
    public function save(Subscription $subscription): void;
}
