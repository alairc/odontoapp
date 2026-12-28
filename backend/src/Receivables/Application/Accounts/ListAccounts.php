<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use DateTimeImmutable;
use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions as PlansPermissions;
use OdontoApp\TreatmentPlans\Contracts\PlanItemSearch;

/**
 * The list of plans and accounts to receive, with plans.view (RN-PLA-005,
 * RN-FIN-023, D-052): filters always applied together; the situation cards
 * count what passes the other filters, and the totals what passes all of
 * them; with a period of payments, the total received in it, and with one of
 * due dates, what is still to pay of the installments due in it. The text
 * searches the patient's name and the plan's procedures, through their
 * modules (rule 1).
 *
 * @phpstan-import-type SituationCounts from AccountsList
 *
 * @phpstan-type AccountItemData array{plan_id: string, number: string, patient: array{id: string, name: string|null}, responsible: array{id: string, name: string|null}, price_table: array{id: string, name: string|null}, approved_on: string, total_cents: int, paid_cents: int, open_cents: int, overdue_cents: int, overdue_installments: int, due_cents: int|null, received_cents: int|null, settled: bool, settled_on: string|null, overdue: bool, next_due_date: string|null, installments_count: int, paid_installments: int}
 * @phpstan-type AccountTotalsData array{count: int, total_cents: int, paid_cents: int, open_cents: int, overdue_cents: int, due_cents: int|null, received_cents: int|null}
 * @phpstan-type AccountListData array{data: list<AccountItemData>, counts: SituationCounts, totals: AccountTotalsData, meta: array{page: int, per_page: int, pages: int}}
 */
#[RequiresPermission(PlansPermissions::PLANS_VIEW)]
final readonly class ListAccounts
{
    public const int PER_PAGE = 25;

    /** Patients and plans the text may find; more than that, the user narrows the text. */
    public const int SEARCH_LIMIT = 500;

    public const array STATUSES = ['open', 'settled', 'overdue'];

    public const array PERIODS = ['due', 'paid'];

    public function __construct(
        private Authorizer $authorizer,
        private AccountsList $accounts,
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private PriceTables $tables,
        private PlanItemSearch $items,
        private Clock $clock,
    ) {}

    /**
     * @return AccountListData
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED with every broken filter
     */
    public function handle(Actor $actor, AccountFilters $filters): array
    {
        $this->authorizer->check($actor, new Permission(PlansPermissions::PLANS_VIEW));

        $violations = new Violations;

        if ($filters->status !== null && ! in_array($filters->status, self::STATUSES, true)) {
            $violations->add(new Violation('ACCOUNT_STATUS_INVALID', 'Escolha em aberto, quitados ou em atraso.', 'status'));
        }

        if ($filters->period !== null && ! in_array($filters->period, self::PERIODS, true)) {
            $violations->add(new Violation('PERIOD_KIND_INVALID', 'Escolha o período por vencimento ou por pagamento.', 'period'));
        }

        $from = $this->date($filters->from, 'from', $violations);
        $to = $this->date($filters->to, 'to', $violations);

        if ($from !== null && $to !== null && $from > $to) {
            $violations->add(new Violation('PERIOD_INVALID', 'O início do período vem antes do fim.', 'to'));
        }

        foreach (['patient_id' => $filters->patientId, 'price_table_id' => $filters->priceTableId, 'responsible_id' => $filters->responsibleId] as $field => $id) {
            if ($id !== null) {
                $violations->collect($field, static fn (): Uuid => new Uuid($id));
            }
        }

        if ($filters->page < 1) {
            $violations->add(new Violation('PAGE_INVALID', 'Página inválida.', 'page'));
        }

        $violations->throwIfAny();

        $period = $filters->period ?? ($from !== null || $to !== null ? 'due' : null);
        $search = self::blankToNull($filters->search);
        $found = $this->accounts->find(new AccountCriteria(
            $this->clock->today()->format('Y-m-d'),
            $filters->status,
            $period,
            $from,
            $to,
            $filters->patientId,
            self::blankToNull($filters->number),
            $filters->priceTableId,
            $filters->responsibleId,
            $search === null ? null : array_keys($this->patients->withNameContaining($search, self::SEARCH_LIMIT)),
            $search === null ? null : $this->items->approvedWithItemContaining($search, self::SEARCH_LIMIT),
            self::PER_PAGE,
            ($filters->page - 1) * self::PER_PAGE,
        ));

        $rows = $found['rows'];
        $patients = $this->patients->activeNames(array_map(static fn (array $row): Uuid => new Uuid($row['patient_id']), $rows));
        $users = $this->users->names(array_map(static fn (array $row): Uuid => new Uuid($row['responsible_id']), $rows));
        $tables = [];

        foreach (array_unique(array_column($rows, 'price_table_id')) as $tableId) {
            $tables[$tableId] = $this->tables->table(new Uuid($tableId))['name'] ?? null;
        }

        $duePeriod = $period === 'due';
        $paidPeriod = $period === 'paid';

        return [
            'data' => array_map(static fn (array $row): array => [
                'plan_id' => $row['plan_id'],
                'number' => $row['number'],
                'patient' => ['id' => $row['patient_id'], 'name' => $patients[$row['patient_id']] ?? null],
                'responsible' => ['id' => $row['responsible_id'], 'name' => $users[$row['responsible_id']] ?? null],
                'price_table' => ['id' => $row['price_table_id'], 'name' => $tables[$row['price_table_id']] ?? null],
                'approved_on' => $row['approved_on'],
                'total_cents' => $row['total_cents'],
                'paid_cents' => $row['paid_cents'],
                'open_cents' => $row['open_cents'],
                'overdue_cents' => $row['overdue_cents'],
                'overdue_installments' => $row['overdue_installments'],
                'due_cents' => $duePeriod ? $row['due_cents'] : null,
                'received_cents' => $paidPeriod ? $row['received_cents'] : null,
                'settled' => $row['open_cents'] <= 0,
                'settled_on' => $row['open_cents'] <= 0 ? $row['last_paid_on'] : null,
                'overdue' => $row['overdue_cents'] > 0,
                'next_due_date' => $row['next_due_date'],
                'installments_count' => $row['installments_count'],
                'paid_installments' => $row['paid_installments'],
            ], $rows),
            'counts' => $found['counts'],
            'totals' => [
                ...$found['totals'],
                'due_cents' => $duePeriod ? $found['totals']['due_cents'] : null,
                'received_cents' => $paidPeriod ? $found['totals']['received_cents'] : null,
            ],
            'meta' => [
                'page' => $filters->page,
                'per_page' => self::PER_PAGE,
                'pages' => (int) ceil($found['totals']['count'] / self::PER_PAGE),
            ],
        ];
    }

    private function date(?string $date, string $field, Violations $violations): ?string
    {
        if ($date === null) {
            return null;
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->clock->timeZone());

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            $violations->add(new Violation('DATE_INVALID', 'Data inválida.', $field));

            return null;
        }

        return $date;
    }

    private static function blankToNull(?string $text): ?string
    {
        $trimmed = $text === null ? '' : trim($text);

        return $trimmed === '' ? null : $trimmed;
    }
}
