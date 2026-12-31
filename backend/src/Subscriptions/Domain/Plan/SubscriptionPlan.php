<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Plan;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanDefinition;

/**
 * A plan of the platform (RN-ASS-002). Name, description and whether the site
 * shows it change in place; price, period and limits make a new version, and the
 * accounts stay in the one they hired (RN-ASS-005). It is never deleted, only
 * deactivated (RN-ASS-006).
 */
final class SubscriptionPlan extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private FreeText $name,
        private FreeText $description,
        private bool $visibleOnSite,
        private bool $active,
        private PlanVersion $current,
        private readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {}

    public static function create(Uuid $id, PlanDefinition $definition, DateTimeImmutable $now): self
    {
        return new self($id, $definition->name, $definition->description, $definition->visibleOnSite, true, new PlanVersion(1, $definition->terms, $now), $now, $now);
    }

    /** Rebuilds a stored plan (repository only). */
    public static function restore(
        Uuid $id,
        PlanDefinition $definition,
        bool $active,
        int $versionNumber,
        DateTimeImmutable $versionCreatedAt,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt,
        int $version,
    ): self {
        $plan = new self($id, $definition->name, $definition->description, $definition->visibleOnSite, $active, new PlanVersion($versionNumber, $definition->terms, $versionCreatedAt), $createdAt, $updatedAt);
        $plan->restoreVersion($version);

        return $plan;
    }

    public function edit(PlanDefinition $definition, DateTimeImmutable $now): void
    {
        $this->name = $definition->name;
        $this->description = $definition->description;
        $this->visibleOnSite = $definition->visibleOnSite;
        $this->updatedAt = $now;

        if (! $definition->terms->equals($this->current->terms)) {
            $this->current = new PlanVersion($this->current->number + 1, $definition->terms, $now);
        }
    }

    /** Off: it leaves the site and takes no new account; the ones it has stay (RN-ASS-006). */
    public function changeAvailability(bool $active, DateTimeImmutable $now): void
    {
        if ($this->active === $active) {
            throw DomainException::conflict('SUBSCRIPTION_PLAN_UNCHANGED', $active ? 'Este plano já está ativo.' : 'Este plano já está desativado.');
        }

        $this->active = $active;
        $this->updatedAt = $now;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function name(): FreeText
    {
        return $this->name;
    }

    public function description(): FreeText
    {
        return $this->description;
    }

    public function isVisibleOnSite(): bool
    {
        return $this->visibleOnSite;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function current(): PlanVersion
    {
        return $this->current;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
