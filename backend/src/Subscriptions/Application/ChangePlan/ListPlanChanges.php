<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ChangePlan;

use DateTimeInterface;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequest;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;

/**
 * The requests of the clinic to change plans, for the titular (RN-ASS-072). The
 * reason of a rejection is internal: it does not come here.
 *
 * @phpstan-type PlanChangeData array{request_id: string, plan_id: string, plan_name: string, price_cents: int, billing_period: string, status: string, requested_at: string, decided_at: string|null}
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-ASS-072); checked here.')]
final readonly class ListPlanChanges
{
    public function __construct(private PlanChangeRequestRepository $requests) {}

    /**
     * @return list<PlanChangeData> the newest first
     *
     * @throws DomainException SUBSCRIPTION_TITULAR_ONLY
     */
    public function handle(Actor $actor): array
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('SUBSCRIPTION_TITULAR_ONLY', 'Só o titular da conta vê a assinatura.');
        }

        return array_map(static fn (PlanChangeRequest $request): array => [
            'request_id' => $request->id()->value,
            'plan_id' => $request->plan()->planId->value,
            'plan_name' => $request->plan()->name,
            'price_cents' => $request->plan()->price->cents,
            'billing_period' => $request->plan()->period->value,
            'status' => $request->status()->value,
            'requested_at' => $request->requestedAt()->format(DateTimeInterface::ATOM),
            'decided_at' => $request->decidedAt()?->format(DateTimeInterface::ATOM),
        ], $this->requests->all());
    }
}
