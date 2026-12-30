<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Financial;

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Receivables\Contracts\OverdueAccounts;
use OdontoApp\Reporting\Application\Authorization\FinancialAccess;
use OdontoApp\Reporting\Application\Authorization\FinancialScope;
use OdontoApp\Reporting\Application\Reports\ReportInput;
use OdontoApp\Reporting\Application\Reports\ReportLog;
use OdontoApp\Reporting\Application\Reports\ReportPage;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Who owes (RN-REL-020): a line per plan with overdue installments, with the
 * patient's subtotal and the total of the clinic, counted by Receivables
 * (ADR-0018); here come the names, the masked CPF and the mobile (RN-REL-011).
 * With reports.financial, or a Professional's own plans without it
 * (RN-REL-003). Each generation is audited (RN-REL-025).
 *
 * @phpstan-import-type OverdueInstallment from OverdueAccounts
 * @phpstan-import-type OverdueTotals from OverdueAccounts
 * @phpstan-import-type PageMeta from ReportPage
 *
 * @phpstan-type OverdueLine array{patient: array{id: string, name: string|null, masked_cpf: string|null, mobile: string|null, overdue_cents: int}, plan: array{id: string, number: string}, responsible: array{id: string, name: string|null}, price_table: array{id: string, name: string|null}, overdue_cents: int, days_overdue: int, installments: list<OverdueInstallment>}
 * @phpstan-type OverdueReportData array{data: list<OverdueLine>, totals: OverdueTotals, responsible_id: string|null, meta: PageMeta}
 */
#[RequiresPermission(Permissions::REPORTS_FINANCIAL)]
final readonly class ViewOverdueReport
{
    public function __construct(
        private Authorizer $authorizer,
        private FinancialAccess $access,
        private OverdueAccounts $accounts,
        private ClinicPatients $patients,
        private ClinicProfessionals $professionals,
        private PriceTables $tables,
        private ReportLog $log,
        private Clock $clock,
    ) {}

    /**
     * @return OverdueReportData
     *
     * @throws DomainException FORBIDDEN, or VALIDATION_FAILED with every broken filter
     */
    public function handle(Actor $actor, OverdueFilters $filters): array
    {
        $input = new ReportInput;
        $responsible = $input->professional($actor, $filters->responsible, 'responsible');
        $table = $input->id($filters->priceTableId, 'price_table_id');
        $period = $input->period($filters->from, $filters->to, false);
        $page = $input->page($filters->page, $filters->generation, $filters->format);
        $input->throwIfAny();

        $scope = $this->access->scopeFor($actor, $responsible) ?? new FinancialScope($responsible);
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL), $scope);
        $responsible = $scope->responsibleId;
        $found = $this->accounts->overdueOn(
            $this->clock->today()->format('Y-m-d'),
            $period['from'],
            $period['to'],
            $responsible,
            $table,
            $page->limit(),
            $page->offset(),
        );
        $page->assertFits($found['totals']['plans']);
        $rows = $found['rows'];
        $patients = $this->patients->activeReportContacts(self::ids(array_column($rows, 'patient_id')));
        $professionals = $this->professionals->names(self::ids(array_column($rows, 'responsible_id')));
        $tables = $this->tables->names(self::ids(array_column($rows, 'price_table_id')));
        $generation = $this->log->generated($actor, ReportKey::Overdue, [
            'responsible_id' => $responsible?->value,
            'price_table_id' => $table?->value,
            'from' => $period['from'],
            'to' => $period['to'],
        ], $found['totals']['plans'], $page);

        return [
            'data' => array_map(static fn (array $row): array => [
                'patient' => [
                    'id' => $row['patient_id'],
                    'name' => $patients[$row['patient_id']]['name'] ?? null,
                    'masked_cpf' => $patients[$row['patient_id']]['masked_cpf'] ?? null,
                    'mobile' => $patients[$row['patient_id']]['mobile'] ?? null,
                    'overdue_cents' => $row['patient_overdue_cents'],
                ],
                'plan' => ['id' => $row['plan_id'], 'number' => $row['plan_number']],
                'responsible' => ['id' => $row['responsible_id'], 'name' => $professionals[$row['responsible_id']] ?? null],
                'price_table' => ['id' => $row['price_table_id'], 'name' => $tables[$row['price_table_id']] ?? null],
                'overdue_cents' => $row['overdue_cents'],
                'days_overdue' => $row['days_overdue'],
                'installments' => $row['installments'],
            ], $rows),
            'totals' => $found['totals'],
            'responsible_id' => $responsible?->value,
            'meta' => $page->meta($found['totals']['plans'], $generation),
        ];
    }

    /**
     * @param  list<string>  $ids
     * @return list<Uuid>
     */
    private static function ids(array $ids): array
    {
        return array_map(static fn (string $id): Uuid => new Uuid($id), $ids);
    }
}
