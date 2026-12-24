<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Contracts\Permissions;
use OdontoApp\Scheduling\Domain\AppointmentKind;
use OdontoApp\Scheduling\Domain\AppointmentRepository;
use OdontoApp\Scheduling\Domain\ValueObject\AppointmentTime;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Books a repeated treatment or commitment, with schedule.manage (RN-AGE-048).
 * The dates are worked out again here, as in the preview: the agenda may have
 * changed since.
 *
 * - Treatment (RN-AGE-017, CA-AGE-011): each free date becomes an independent
 *   appointment; the skipped and the left-out ones come back in "skipped".
 * - Commitment (RN-AGE-012, D-063, CA-AGE-005): all or nothing. Days without
 *   attendance are skipped; any conflict on a day of attendance refuses the
 *   whole series, with every reason of every day.
 *
 * With no free date, nothing is booked (SERIES_WITHOUT_FREE_DATE). The
 * warnings of every free date must be confirmed, by code, as in a single
 * booking (T-164). Everything goes in one transaction: if another request
 * takes one of the times meanwhile, the database refuses it (T-156) and
 * nothing is booked (T-178).
 *
 * @phpstan-import-type AppointmentData from AppointmentView
 */
#[RequiresPermission(Permissions::SCHEDULE_MANAGE)]
final readonly class ScheduleAppointmentSeries
{
    public const string SERIES_WITHOUT_FREE_DATE = 'SERIES_WITHOUT_FREE_DATE';

    public function __construct(
        private Authorizer $authorizer,
        private ProfessionalAgendas $professionals,
        private AppointmentSeries $series,
        private AppointmentRepository $appointments,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return array{data: list<AppointmentData>, skipped: list<array<string, mixed>>}
     *
     * @throws DomainException FORBIDDEN, PROFESSIONAL_NOT_FOUND, VALIDATION_FAILED, a refusal of a commitment's day
     *                         (OUTSIDE_WORKING_HOURS, SLOT_BLOCKED, APPOINTMENT_CONFLICT…), SERIES_WITHOUT_FREE_DATE
     *                         or CONFIRMATION_REQUIRED
     */
    public function handle(AppointmentSeriesCommand $command): array
    {
        $booking = $command->booking;
        $this->authorizer->check($booking->actor, new Permission(Permissions::SCHEDULE_MANAGE));
        $this->professionals->assertHasAgenda($booking->professionalId);

        $plan = $this->series->plan($command);
        $draft = $plan->draft;

        if ($draft->kind === AppointmentKind::Commitment) {
            AppointmentChecks::refuse(SeriesPlan::reasonsOf($plan->withStatus(SeriesDate::CONFLICT)));
        }

        $free = $plan->withStatus(SeriesDate::FREE);

        if ($free === []) {
            throw new DomainException(ErrorKind::BusinessRule, self::SERIES_WITHOUT_FREE_DATE, 'Nenhuma das datas está livre.', [], null, SeriesPlan::reasonsOf($plan->notBooked()));
        }

        AppointmentChecks::requireConfirmation(AppointmentChecks::unconfirmed($plan->warnings(), $booking->confirmations));

        return $this->transactions->transactional(function () use ($booking, $draft, $free, $plan): array {
            $timeZone = $this->clock->timeZone();
            $now = $this->clock->now();
            $booked = [];

            foreach ($free as $date) {
                /** @var AppointmentTime $time */
                $time = $date->time;
                $appointment = $draft->book(Uuid::generate($this->clock), $this->tenant->clinicId(), $time, $timeZone, $booking->actor->userId, $now);
                $this->appointments->save($appointment);
                $this->audit->record($draft->auditEntry($appointment, $booking->actor->userId, $booking->confirmations, [
                    'series_position' => (string) $date->occurrence->position,
                    'series_size' => (string) count($plan->dates),
                ]));
                $booked[] = AppointmentView::of($appointment, $timeZone);
            }

            return [
                'data' => $booked,
                'skipped' => array_map(static fn (SeriesDate $date): array => $date->toArray(), $plan->notBooked()),
            ];
        });
    }
}
