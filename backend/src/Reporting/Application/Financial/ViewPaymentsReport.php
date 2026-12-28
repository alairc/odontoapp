<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Financial;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Contracts\ReceivedPayments;
use OdontoApp\Reporting\Application\Authorization\FinancialAccess;
use OdontoApp\Reporting\Application\Authorization\FinancialScope;
use OdontoApp\Reporting\Application\Reports\ReportInput;
use OdontoApp\Reporting\Application\Reports\ReportKey;
use OdontoApp\Reporting\Application\Reports\ReportLog;
use OdontoApp\Reporting\Application\Reports\ReportPage;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\PlanRefunds;

/**
 * The payments of a period (RN-REL-024): what RN-REL-004 counts as received,
 * line by line, with the sums by method and by responsible; what was given
 * back in the period stays apart, never discounted. A removed patient's
 * payment counts, without the name (RN-PAC-030). With reports.financial, or a
 * Professional's own plans without it (RN-REL-003). Each generation is audited
 * (RN-REL-025).
 *
 * @phpstan-import-type PageMeta from ReportPage
 * @phpstan-import-type ReceivedByMethod from ReceivedPayments
 *
 * @phpstan-type PaymentLine array{id: string, paid_on: string, patient: array{id: string, name: string|null, removed: bool}, plan: array{id: string, number: string}, installment_number: int, payment_method: string, responsible: array{id: string, name: string|null}, amount_cents: int}
 * @phpstan-type PaymentsReportData array{data: list<PaymentLine>, totals: array{payments: int, cents: int, refunded_cents: int}, by_method: list<ReceivedByMethod>, by_responsible: list<array{responsible: array{id: string, name: string|null}, payments: int, cents: int}>, responsible_id: string|null, meta: PageMeta}
 */
#[RequiresPermission(Permissions::REPORTS_FINANCIAL)]
final readonly class ViewPaymentsReport
{
    public function __construct(
        private Authorizer $authorizer,
        private FinancialAccess $access,
        private ReceivedPayments $payments,
        private PlanRefunds $refunds,
        private ClinicPatients $patients,
        private ClinicProfessionals $professionals,
        private ReportLog $log,
    ) {}

    /**
     * @return PaymentsReportData
     *
     * @throws DomainException FORBIDDEN, or VALIDATION_FAILED with every broken filter
     */
    public function handle(Actor $actor, PaymentsFilters $filters): array
    {
        $input = new ReportInput;
        $period = $input->period($filters->from, $filters->to, true);
        $method = $filters->paymentMethod;

        if ($method !== null && ! array_key_exists($method, InstallmentSchedules::PAYMENT_METHOD_LABELS)) {
            $input->add('PAYMENT_METHOD_INVALID', 'Escolha uma forma de pagamento da lista.', 'payment_method');
        }

        $responsible = $input->professional($actor, $filters->responsible, 'responsible');
        $page = $input->page($filters->page, $filters->generation);
        $input->throwIfAny();

        $scope = $this->access->scopeFor($actor, $responsible) ?? new FinancialScope($responsible);
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL), $scope);
        $responsible = $scope->responsibleId;
        $from = (string) $period['from'];
        $to = (string) $period['to'];
        $found = $this->payments->between($from, $to, $method, $responsible, ReportPage::PER_PAGE, $page->offset());
        $rows = $found['rows'];
        $count = array_sum(array_column($found['by_method'], 'payments'));
        $patients = $this->patients->activeNames(self::ids(array_column($rows, 'patient_id')));
        $professionals = $this->professionals->names(self::ids(array_column($found['by_responsible'], 'responsible_id')));
        $person = static fn (string $id): array => ['id' => $id, 'name' => $professionals[$id] ?? null];
        $generation = $this->log->screen($actor, ReportKey::Payments, [
            'from' => $from,
            'to' => $to,
            'payment_method' => $method,
            'responsible_id' => $responsible?->value,
        ], $count, $page->generation);

        return [
            'data' => array_map(static fn (array $row): array => [
                'id' => $row['payment_id'],
                'paid_on' => $row['paid_on'],
                'patient' => ['id' => $row['patient_id'], 'name' => $patients[$row['patient_id']] ?? null, 'removed' => ! isset($patients[$row['patient_id']])],
                'plan' => ['id' => $row['plan_id'], 'number' => $row['plan_number']],
                'installment_number' => $row['installment_number'],
                'payment_method' => $row['payment_method'],
                'responsible' => $person($row['responsible_id']),
                'amount_cents' => $row['amount_cents'],
            ], $rows),
            'totals' => [
                'payments' => $count,
                'cents' => array_sum(array_column($found['by_method'], 'cents')),
                'refunded_cents' => $this->refunds->refundedCents($from, $to, $responsible, $method),
            ],
            'by_method' => $found['by_method'],
            'by_responsible' => array_map(static fn (array $sum): array => [
                'responsible' => $person($sum['responsible_id']),
                'payments' => $sum['payments'],
                'cents' => $sum['cents'],
            ], $found['by_responsible']),
            'responsible_id' => $responsible?->value,
            'meta' => $page->meta($count, $generation),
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
