<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequest;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeStatus;
use OdontoApp\Subscriptions\Domain\PlanChange\RequestedPlan;
use stdClass;

/**
 * subscriptions.plan_change_requests under RLS. Both roles use it: the
 * application asks and replaces, the backoffice decides. rejection_reason is
 * never read here, because odonto_app has no grant on it.
 */
final readonly class PostgresPlanChangeRequestRepository implements PlanChangeRequestRepository
{
    public const string TABLE = 'subscriptions.plan_change_requests';

    private const array COLUMNS = [
        'request_id', 'clinic_id', 'from_plan_id', 'from_plan_version', 'plan_id', 'plan_version', 'plan_name', 'price_cents', 'billing_period',
        'exam_storage_bytes', 'requested_by', 'requested_at', 'status', 'decided_at', 'version',
    ];

    public function __construct(private DatabaseManager $db) {}

    public function openForUpdate(): ?PlanChangeRequest
    {
        $row = $this->table()->where('status', PlanChangeStatus::Open->value)->lockForUpdate()->first(self::COLUMNS);

        return $row instanceof stdClass ? self::restore($row) : null;
    }

    public function getForUpdate(Uuid $id): PlanChangeRequest
    {
        $row = $this->table()->where('request_id', $id->value)->lockForUpdate()->first(self::COLUMNS);

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PLAN_CHANGE_NOT_FOUND', 'Pedido de troca de plano não encontrado.');
        }

        return self::restore($row);
    }

    public function all(): array
    {
        return array_values(array_map(self::restore(...), $this->table()->orderByDesc('requested_at')->orderByDesc('request_id')->get(self::COLUMNS)->all()));
    }

    public function save(PlanChangeRequest $request): void
    {
        if ($request->version() === 0) {
            $this->insert($request);
        } else {
            $row = ['status' => $request->status()->value, 'decided_at' => Timestamp::ofNullable($request->decidedAt()), 'version' => $request->version() + 1];

            // Only the backoffice rejects; odonto_app has no grant on the column.
            if ($request->rejectionReason() !== null) {
                $row['rejection_reason'] = $request->rejectionReason();
            }

            if ($this->table()->where('request_id', $request->id()->value)->where('version', $request->version())->update($row) !== 1) {
                throw self::conflict();
            }
        }

        $request->markPersisted();
    }

    private function insert(PlanChangeRequest $request): void
    {
        try {
            $this->table()->insert([
                'request_id' => $request->id()->value,
                'clinic_id' => $request->clinicId()->value,
                'from_plan_id' => $request->fromPlanId()->value,
                'from_plan_version' => $request->fromVersion(),
                'plan_id' => $request->plan()->planId->value,
                'plan_version' => $request->plan()->version,
                'plan_name' => $request->plan()->name,
                'price_cents' => $request->plan()->price->cents,
                'billing_period' => $request->plan()->period->value,
                'exam_storage_bytes' => $request->examStorageBytes(),
                'requested_by' => $request->requestedBy()->value,
                'requested_at' => Timestamp::of($request->requestedAt()),
                'status' => $request->status()->value,
                'version' => 1,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two requests at the same moment: only one stays open.
            throw self::conflict();
        }
    }

    private function table(): Builder
    {
        return $this->db->connection()->table(self::TABLE);
    }

    private static function conflict(): DomainException
    {
        return DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
    }

    private static function restore(stdClass $row): PlanChangeRequest
    {
        return PlanChangeRequest::restore(
            new Uuid($row->request_id),
            new Uuid($row->clinic_id),
            new Uuid($row->from_plan_id),
            $row->from_plan_version,
            new RequestedPlan(new Uuid($row->plan_id), $row->plan_version, $row->plan_name, Money::fromCents($row->price_cents), BillingPeriod::from($row->billing_period)),
            $row->exam_storage_bytes,
            new Uuid($row->requested_by),
            Timestamp::parse($row->requested_at),
            PlanChangeStatus::from($row->status),
            Timestamp::parseNullable($row->decided_at),
            $row->version,
        );
    }
}
