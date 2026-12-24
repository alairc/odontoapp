<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface WaitlistRequestRepository
{
    public function find(Uuid $id): ?WaitlistRequest;

    /**
     * @throws DomainException WAITLIST_REQUEST_NOT_FOUND (404)
     */
    public function get(Uuid $id): WaitlistRequest;

    /**
     * Inserts a new request or updates a stored one at its version.
     *
     * @throws DomainException VERSION_CONFLICT (409) when someone saved it first
     */
    public function save(WaitlistRequest $request): void;

    /**
     * The requests on the list on the day: open, with no last day or one not
     * before it; oldest first (RN-AGE-051).
     *
     * @return list<WaitlistRequest>
     */
    public function onList(CalendarDate $today): array;

    /**
     * Every request of the patient, in any status, newest first (RN-AGE-052).
     *
     * @return list<WaitlistRequest>
     */
    public function ofPatient(Uuid $patientId): array;
}
