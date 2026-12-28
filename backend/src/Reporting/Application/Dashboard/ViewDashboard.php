<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Dashboard;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Receivables\Contracts\FinancialNumbers;
use OdontoApp\Reporting\Application\Authorization\FinancialAccess;
use OdontoApp\Reporting\Application\Authorization\FinancialScope;
use OdontoApp\Reporting\Domain\DashboardDates;
use OdontoApp\Scheduling\Contracts\AgendaNumbers;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\PlanRefunds;

/**
 * The dashboard of the clinic today (RN-REL-001 to RN-REL-005): each number
 * asked to its owner module, never computed again here (ADR-0018). Every user
 * sees the agenda; the financial part follows RN-REL-003 and is null for who
 * may see none of it. A Professional starts on their own numbers.
 *
 * @phpstan-type PeriodCents array{from: string, to: string, cents: int}
 * @phpstan-type AgendaData array{appointments: int, missed: int, patients_to_return: int, return_months: int, by_professional: list<array{professional: array{id: string, name: string|null}, appointments: int, missed: int}>}
 * @phpstan-type FinancialData array{responsible_id: string|null, received: array{from: string, to: string, cents: int, refunded_cents: int, previous: PeriodCents}, due_today_cents: int, due_next_days: PeriodCents, overdue: array{cents: int, installments: int, patients: int}}
 * @phpstan-type DashboardData array{date: string, generated_at: string, professional_id: string|null, agenda: AgendaData, financial: FinancialData|null}
 */
#[NoPermissionRequired(reason: 'Every user sees the agenda numbers (RN-REL-002); FinancialAccess asks the Authorizer for the financial ones (RN-REL-003).')]
final readonly class ViewDashboard
{
    /** The filter that asks for the whole clinic. */
    public const string WHOLE_CLINIC = 'all';

    public function __construct(
        private FinancialAccess $access,
        private AgendaNumbers $agenda,
        private FinancialNumbers $financial,
        private PlanRefunds $refunds,
        private ClinicProfessionals $professionals,
        private Clock $clock,
    ) {}

    /**
     * @param  string|null  $professional  an id, "all" or, null, the start of who asks (RN-REL-003)
     * @return DashboardData
     *
     * @throws DomainException VALIDATION_FAILED with UUID_INVALID (professional)
     */
    public function handle(Actor $actor, ?string $professional): array
    {
        $professionalId = $this->professional($actor, $professional);
        $now = $this->clock->now();
        $dates = new DashboardDates($this->clock->today());
        $scope = $this->access->scopeFor($actor, $professionalId);

        return [
            'date' => self::day($dates->today),
            'generated_at' => $now->format(DateTimeInterface::ATOM),
            'professional_id' => $professionalId?->value,
            'agenda' => $this->agendaNumbers($dates, $now, $professionalId),
            'financial' => $scope === null ? null : $this->financialNumbers($dates, $scope),
        ];
    }

    private function professional(Actor $actor, ?string $asked): ?Uuid
    {
        if ($asked === null) {
            return $actor->professional ? $actor->userId : null;
        }

        if ($asked === self::WHOLE_CLINIC) {
            return null;
        }

        $violations = new Violations;
        $id = $violations->collect('professional', static fn (): Uuid => new Uuid($asked));
        $violations->throwIfAny();

        return $id;
    }

    /**
     * @return AgendaData
     */
    private function agendaNumbers(DashboardDates $dates, DateTimeImmutable $now, ?Uuid $professionalId): array
    {
        $rows = $this->agenda->ofDay($dates->today, $professionalId);
        $names = $this->professionals->names(array_map(static fn (array $row): Uuid => new Uuid($row['professional_id']), $rows));
        $byProfessional = array_map(static fn (array $row): array => [
            'professional' => ['id' => $row['professional_id'], 'name' => $names[$row['professional_id']] ?? null],
            'appointments' => $row['appointments'],
            'missed' => $row['missed'],
        ], $rows);
        usort($byProfessional, static fn (array $a, array $b): int => [$a['professional']['name'], $a['professional']['id']] <=> [$b['professional']['name'], $b['professional']['id']]);

        return [
            'appointments' => array_sum(array_column($rows, 'appointments')),
            'missed' => array_sum(array_column($rows, 'missed')),
            'patients_to_return' => $this->agenda->patientsToReturn($dates->lastSeenUntil(), $now, $professionalId),
            'return_months' => DashboardDates::RETURN_MONTHS,
            'by_professional' => $byProfessional,
        ];
    }

    /**
     * @return FinancialData
     */
    private function financialNumbers(DashboardDates $dates, FinancialScope $scope): array
    {
        $responsible = $scope->responsibleId;
        $today = self::day($dates->today);
        $month = self::day($dates->monthStart());
        $previousFrom = self::day($dates->previousMonthStart());
        $previousTo = self::day($dates->previousMonthEnd());
        $nextFrom = self::day($dates->nextDaysStart());
        $nextTo = self::day($dates->nextDaysEnd());
        $overdue = $this->financial->overdue($today, $responsible);

        return [
            'responsible_id' => $responsible?->value,
            'received' => [
                'from' => $month,
                'to' => $today,
                'cents' => $this->financial->receivedCents($month, $today, $responsible),
                'refunded_cents' => $this->refunds->refundedCents($month, $today, $responsible),
                'previous' => [
                    'from' => $previousFrom,
                    'to' => $previousTo,
                    'cents' => $this->financial->receivedCents($previousFrom, $previousTo, $responsible),
                ],
            ],
            'due_today_cents' => $this->financial->dueCents($today, $today, $responsible),
            'due_next_days' => ['from' => $nextFrom, 'to' => $nextTo, 'cents' => $this->financial->dueCents($nextFrom, $nextTo, $responsible)],
            'overdue' => $overdue,
        ];
    }

    private static function day(DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d');
    }
}
