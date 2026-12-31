<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\AccountStanding;

use DateTimeImmutable;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\AccountStandings;
use OdontoApp\Subscriptions\Application\Port\BillingContact;
use OdontoApp\Subscriptions\Application\Port\BillingGateway;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Contracts\Events\V1\SubscriptionBecameDelinquent;
use OdontoApp\Subscriptions\Contracts\Events\V1\SubscriptionReactivated;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;

/**
 * Tells once that the account was blocked, by event and e-mail (RN-ASS-061), and
 * that it is free again, by event (RN-ASS-065). Called by the routine and by
 * every change on an invoice, inside the transaction and the tenant of the caller.
 *
 * It decides no access: that comes from the dates (ADR-0013 §3). A suspended
 * account hears nothing until it is reactivated.
 */
final readonly class DelinquencyAnnouncer
{
    public function __construct(
        private AccountStandings $standings,
        private SubscriptionRepository $subscriptions,
        private InvoiceRepository $invoices,
        private BillingGateway $gateway,
        private InvoiceMailer $mailer,
        private EventPublisher $events,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException SUBSCRIPTION_NOT_FOUND
     */
    public function announce(BillingContact $contact): void
    {
        $subscription = $this->subscriptions->getForUpdate();
        $standing = $this->standings->current();
        $since = $standing->delinquentSince();
        $announced = $subscription->delinquencyAnnouncedOn() !== null;

        if ($standing->suspended || ($since !== null) === $announced) {
            return;
        }

        $now = $this->clock->now();
        $eventId = Uuid::generate($this->clock);

        if ($since === null) {
            $subscription->announceReactivation($now);
            $this->events->publish(new SubscriptionReactivated($eventId, $now, $subscription->id(), $standing->today));
        } else {
            $subscription->announceDelinquency($standing->today, $now);
            $this->events->publish(new SubscriptionBecameDelinquent($eventId, $now, $subscription->id(), $since));
            $this->mailer->accountBlocked($subscription, $standing->today, $this->blocking($standing->today), $contact, $this->gateway->howToPay());
        }

        $this->subscriptions->save($subscription);
    }

    /** @return list<Invoice> */
    private function blocking(DateTimeImmutable $today): array
    {
        return array_values(array_filter($this->invoices->all(), static fn (Invoice $invoice): bool => $invoice->blocksOn($today)));
    }
}
