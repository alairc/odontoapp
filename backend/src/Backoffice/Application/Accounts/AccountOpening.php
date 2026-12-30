<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularWelcome;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;

/**
 * What every new account goes through, made by the operator (RN-BKO-020) or
 * from a sign-up of the site (RN-ASS-031): the titular and the plan checked
 * before it exists; the plan and the invitation after it was saved, each with
 * its line of the audit. The writes are one transaction per module and tenant
 * (T-039): a failure there leaves the account, "sem plano" or without titular,
 * and the result says why (Q4).
 */
final readonly class AccountOpening
{
    public function __construct(
        private AccountMembers $members,
        private AccountSubscriptions $subscriptions,
        private AccountAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @return Uuid the plan
     *
     * @throws DomainException VALIDATION_FAILED or EMAIL_IN_USE
     */
    public function check(TitularData $titular, string $planId): Uuid
    {
        $violations = new Violations;
        $violations->collectAll(fn () => $this->members->checkTitular($titular));
        $plan = $violations->collectAll(fn (): Uuid => $this->subscriptions->checkPlan($planId));
        $violations->throwIfAny();

        /** @var Uuid $plan */
        return $plan;
    }

    /**
     * @param  bool  $fromSite  the titular gets the welcome of an approved sign-up in place of the invitation
     */
    public function finish(Uuid $clinicId, TitularData $titular, Uuid $planId, Uuid $operator, string $ip, bool $fromSite = false): CreatedAccount
    {
        $planFailure = $this->startSubscription($clinicId, $planId, $operator, $ip);

        try {
            $emailed = $this->members->inviteTitular($clinicId, $titular, $fromSite ? $this->welcome($clinicId) : null);
        } catch (DomainException $failure) {
            return new CreatedAccount($clinicId, $failure, $planFailure);
        }

        $this->audit->record('backoffice.titular_invited', $operator, $ip, $clinicId);

        return new CreatedAccount($clinicId, planFailure: $planFailure, emailed: $emailed);
    }

    /** The plan was deactivated since the check: the account stays "sem plano", and the operator picks another. */
    private function startSubscription(Uuid $clinicId, Uuid $planId, Uuid $operator, string $ip): ?DomainException
    {
        try {
            $this->subscriptions->start($clinicId, $planId, $this->clock->now());
        } catch (DomainException $failure) {
            return $failure;
        }

        $this->audit->record('backoffice.account_plan_defined', $operator, $ip, $clinicId, metadata: ['plan_id' => $planId->value]);

        return null;
    }

    /** RN-ASS-031: the end of the trial or, without one (RN-ASS-041), the first invoice; a free plan has nothing to tell. */
    private function welcome(Uuid $clinicId): TitularWelcome
    {
        $subscription = $this->subscriptions->of([$clinicId])[$clinicId->value] ?? null;

        if ($subscription === null || $subscription->priceCents === 0) {
            return new TitularWelcome;
        }

        // A trial that ends before the approval was never given: the first cycle starts today.
        return $subscription->trialEndsOn < $this->clock->now()
            ? new TitularWelcome(firstInvoiceOn: $subscription->firstCycleOn)
            : new TitularWelcome(trialEndsOn: $subscription->trialEndsOn);
    }
}
