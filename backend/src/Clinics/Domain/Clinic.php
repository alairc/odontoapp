<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain;

use DateTimeImmutable;
use OdontoApp\Clinics\Domain\Event\ClinicRegistered;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The account (tenant): its contractor and its profile (RN-IAM-002). Its ID is
 * the clinic_id of every account table (ADR-0004).
 *
 * The situation of the account (pending, active, delinquent...) belongs to
 * Subscriptions (PRD-009 §8); in phase 2 every account is active (D-033).
 */
final class Clinic extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private Contractor $contractor,
        private ClinicProfile $profile,
        private readonly DateTimeImmutable $registeredAt,
        private DateTimeImmutable $updatedAt,
    ) {}

    public static function register(Uuid $id, Contractor $contractor, ClinicProfile $profile, Uuid $eventId, DateTimeImmutable $registeredAt): self
    {
        $clinic = new self($id, $contractor, $profile, $registeredAt, $registeredAt);
        $clinic->recordThat(new ClinicRegistered($eventId, $id, $registeredAt));

        return $clinic;
    }

    /** Rebuilds a stored clinic (repository only). */
    public static function restore(Uuid $id, Contractor $contractor, ClinicProfile $profile, DateTimeImmutable $registeredAt, DateTimeImmutable $updatedAt, int $version): self
    {
        $clinic = new self($id, $contractor, $profile, $registeredAt, $updatedAt);
        $clinic->restoreVersion($version);

        return $clinic;
    }

    /**
     * New data of the profile: name, phone, addresses, e-mail of the invoice and
     * time zone (RN-BKO-022). The contractor has its own action.
     */
    public function updateProfile(ClinicProfile $profile, DateTimeImmutable $now): void
    {
        $this->profile = $profile;
        $this->updatedAt = $now;
    }

    /**
     * New contractor: type, legal name, document and municipal registration
     * (RN-ASS-028, e.g. a self-employed dentist who opened a company). Only the
     * backoffice does it, with a fresh second factor (RN-BKO-016).
     */
    public function changeContractor(Contractor $contractor, DateTimeImmutable $now): void
    {
        $this->contractor = $contractor;
        $this->updatedAt = $now;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function contractor(): Contractor
    {
        return $this->contractor;
    }

    public function profile(): ClinicProfile
    {
        return $this->profile;
    }

    public function registeredAt(): DateTimeImmutable
    {
        return $this->registeredAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
