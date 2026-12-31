<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowSubscription;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Subscriptions\Application\Port\HiredPlans;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/**
 * The plan the clinic hired and the next invoice, for the titular (RN-ASS-072).
 * The price is the one of the next invoice; a price already announced for later
 * comes apart (RN-ASS-005).
 *
 * @phpstan-type SubscriptionData array{plan_id: string, plan_name: string, price_cents: int, billing_period: string, new_price: array{price_cents: int, from: string}|null, next_invoice_on: string}
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-ASS-072); checked here.')]
final readonly class ShowSubscription
{
    public function __construct(
        private SubscriptionRepository $subscriptions,
        private HiredPlans $plans,
        private Clock $clock,
    ) {}

    /**
     * @return SubscriptionData|null null for an account still without a plan (RN-ASS-025)
     *
     * @throws DomainException SUBSCRIPTION_TITULAR_ONLY
     */
    public function handle(Actor $actor): ?array
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('SUBSCRIPTION_TITULAR_ONLY', 'Só o titular da conta vê a assinatura.');
        }

        $subscription = $this->subscription();

        if ($subscription === null) {
            return null;
        }

        // An invoice the routine has not issued yet takes the price of the day it is issued.
        $billedOn = max($subscription->nextCycleOn(), TrialPeriod::day($this->clock->today()));
        $billed = $subscription->versionBilledOn($billedOn);
        $plan = $this->plans->version($billed);
        $newPriceFrom = $billed === $subscription->planVersion() ? null : $subscription->newPriceFrom();

        return [
            'plan_id' => $subscription->planId()->value,
            'plan_name' => $plan->name,
            'price_cents' => $plan->priceCents,
            'billing_period' => $plan->billingPeriod,
            'new_price' => $newPriceFrom === null ? null : [
                'price_cents' => $this->plans->version($subscription->planVersion())->priceCents,
                'from' => $newPriceFrom->format('Y-m-d'),
            ],
            'next_invoice_on' => $subscription->nextCycleOn()->format('Y-m-d'),
        ];
    }

    private function subscription(): ?Subscription
    {
        try {
            return $this->subscriptions->get();
        } catch (DomainException $error) {
            return $error->kind === ErrorKind::NotFound ? null : throw $error;
        }
    }
}
