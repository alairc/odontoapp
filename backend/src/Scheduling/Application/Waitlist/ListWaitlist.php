<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The waiting list, oldest first, as on the agenda screen (RN-AGE-051); or,
 * for one patient, every request of theirs in any status, newest first: the
 * history of RN-AGE-052.
 *
 * @phpstan-import-type WaitlistRequestData from WaitlistRequestView
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda and its patients (RN-AGE-048, D-062, T-144); only changing the list asks for schedule.manage.')]
final readonly class ListWaitlist
{
    public function __construct(
        private WaitlistBoard $board,
        private WaitlistRequestRepository $requests,
        private Clock $clock,
    ) {}

    /**
     * @return list<WaitlistRequestData>
     *
     * @throws DomainException VALIDATION_FAILED (patient_id)
     */
    public function handle(?string $patientId): array
    {
        $today = $this->board->today();

        if ($patientId === null || $patientId === '') {
            $snapshot = $this->board->load();
            $requests = $snapshot->requests;
            $contacts = $snapshot->contacts;
        } else {
            $violations = new Violations;
            $id = $violations->collect('patient_id', static fn (): Uuid => new Uuid($patientId));
            $violations->throwIfAny();

            /** @var Uuid $id */
            $requests = $this->requests->ofPatient($id);
            $contacts = $this->board->contactsOf($requests);
        }

        $timeZone = $this->clock->timeZone();

        return array_map(static fn (WaitlistRequest $request): array => WaitlistRequestView::of($request, $contacts, $today, $timeZone), $requests);
    }
}
