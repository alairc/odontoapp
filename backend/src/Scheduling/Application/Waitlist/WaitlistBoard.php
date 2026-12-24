<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Scheduling\Domain\WaitlistRequest;
use OdontoApp\Scheduling\Domain\WaitlistRequestRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The waiting list as the reception sees it today: open requests not past
 * their last day (RN-AGE-052), of patients still active (RN-AGE-053), oldest
 * first, with whom to call (RN-AGE-051).
 */
final readonly class WaitlistBoard
{
    public function __construct(
        private WaitlistRequestRepository $requests,
        private ClinicPatients $patients,
        private Clock $clock,
    ) {}

    public function today(): CalendarDate
    {
        return CalendarDate::of($this->clock->today());
    }

    public function load(): WaitlistSnapshot
    {
        $requests = $this->requests->onList($this->today());
        $contacts = $this->contactsOf($requests);

        return new WaitlistSnapshot(
            array_values(array_filter($requests, static fn (WaitlistRequest $request): bool => isset($contacts[$request->patientId()->value]))),
            $contacts,
        );
    }

    /**
     * The contact of each request's patient still active (RN-AGE-053).
     *
     * @param  list<WaitlistRequest>  $requests
     * @return array<string, array{name: string, phone: string|null}>
     */
    public function contactsOf(array $requests): array
    {
        return $this->patients->activeContacts(self::patientIds($requests));
    }

    /**
     * The requests that suit a time on a professional's agenda (RN-AGE-051), oldest first.
     *
     * @return list<WaitlistRequest>
     */
    public static function matching(WaitlistSnapshot $snapshot, Uuid $professionalId, AppointmentTime $time): array
    {
        return array_values(array_filter($snapshot->requests, static fn (WaitlistRequest $request): bool => $request->matches($professionalId, $time)));
    }

    /**
     * @param  list<WaitlistRequest>  $requests
     * @return list<Uuid>
     */
    public static function patientIds(array $requests): array
    {
        $ids = [];

        foreach ($requests as $request) {
            $ids[$request->patientId()->value] = $request->patientId();
        }

        return array_values($ids);
    }
}
