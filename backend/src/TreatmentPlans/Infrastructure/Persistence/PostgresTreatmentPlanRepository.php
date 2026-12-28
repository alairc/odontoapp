<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\TreatmentPlans\Domain\Plans\ItemExecution;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanStatus;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanTerms;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Discount;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ItemCancellation;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanApproval;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanNumber;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanRefund;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Quantity;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;
use OdontoApp\TreatmentPlans\Domain\ValueObject\UnitPrice;
use stdClass;
use UnexpectedValueException;

/**
 * treatment.plans, treatment.plan_items and treatment.plan_item_executions
 * under RLS: a plan of another clinic is never found (ADR-0004), nor a
 * discarded one. On each save the items left out of a draft are deleted and
 * the others upserted in the order typed (the position is a deferred unique
 * key); an approved plan never leaves an item out, it cancels it. Executions
 * are inserted once, at their position in the plan, and then only marked
 * undone.
 */
final readonly class PostgresTreatmentPlanRepository implements TreatmentPlanRepository
{
    public const string PLANS = 'treatment.plans';

    public const string ITEMS = 'treatment.plan_items';

    public const string NUMBERS = 'treatment.plan_numbers';

    public const string EXECUTIONS = 'treatment.plan_item_executions';

    public function __construct(private DatabaseManager $db, private Clock $clock) {}

    public function get(Uuid $id): TreatmentPlan
    {
        $row = $this->db->connection()->table(self::PLANS)
            ->where('plan_id', $id->value)
            ->where('status', '<>', PlanStatus::Discarded->value)
            ->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PLAN_NOT_FOUND', 'Plano não encontrado.');
        }

        return $this->restore($row, $this->itemsOf([$id->value])[$id->value] ?? [], $this->executionsOf([$id->value])[$id->value] ?? []);
    }

    public function save(TreatmentPlan $plan): void
    {
        $terms = $plan->terms();
        $approval = $plan->approval();
        $refund = $plan->refund();
        $row = [
            'responsible_id' => $terms->responsibleId->value,
            'price_table_id' => $terms->priceTableId->value,
            'plan_date' => $terms->planDate->format('Y-m-d'),
            'notes' => $terms->notes?->value,
            'validity_days' => $terms->validityDays,
            'discount_kind' => $terms->discount?->kind->value,
            'discount_value' => $terms->discount?->value,
            'status' => $plan->status()->value,
            'refusal_reason' => $plan->refusalReason()?->value,
            'closed_by' => $plan->closedBy()?->value,
            'closed_at' => Timestamp::ofNullable($plan->closedAt()),
            'approved_by' => $approval?->by->value,
            'approved_at' => Timestamp::ofNullable($approval?->at),
            'payment_method' => $approval?->paymentMethod,
            'installments_count' => $approval?->installmentsCount,
            'down_payment' => $approval?->downPayment,
            'frozen_discount_cents' => $plan->frozenDiscount()?->cents,
            'closure_reason' => $plan->closureReason()?->value,
            'refund_cents' => $refund?->refund->cents,
            'refund_on' => $refund?->refundedOn?->format('Y-m-d'),
            'refund_method' => $refund?->method,
            'retained_cents' => $refund?->retained->cents,
            'retention_reason' => $refund?->retentionReason?->value,
            'updated_by' => $plan->updatedBy()->value,
            'updated_at' => Timestamp::of($plan->updatedAt()),
        ];

        if ($plan->version() === 0) {
            $this->db->connection()->table(self::PLANS)->insert([
                ...$row,
                'plan_id' => $plan->id()->value,
                'clinic_id' => $plan->clinicId()->value,
                'patient_id' => $plan->patientId()->value,
                'number_year' => $plan->number()->year,
                'number_sequence' => $plan->number()->sequence,
                'created_by' => $plan->createdBy()->value,
                'created_at' => Timestamp::of($plan->createdAt()),
                'version' => 1,
            ]);
        } else {
            $updated = $this->db->connection()->table(self::PLANS)
                ->where('plan_id', $plan->id()->value)
                ->where('version', $plan->version())
                ->update([...$row, 'version' => $plan->version() + 1]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }

            $this->db->connection()->table(self::ITEMS)
                ->where('plan_id', $plan->id()->value)
                ->whereNotIn('item_id', array_map(static fn (PlanItem $item): string => $item->id->value, $plan->items()))
                ->delete();
        }

        $items = [];

        foreach ($plan->items() as $position => $item) {
            $items[] = [
                'item_id' => $item->id->value,
                'clinic_id' => $plan->clinicId()->value,
                'plan_id' => $plan->id()->value,
                'position' => $position,
                'procedure_id' => $item->procedureId->value,
                'description' => $item->description->value,
                'unit_price_cents' => $item->unitPrice->amount->cents,
                'quantity' => $item->quantity->value,
                'teeth' => json_encode($item->place->teeth, JSON_THROW_ON_ERROR),
                'region' => $item->place->region?->value,
                'faces' => json_encode($item->place->faceCodes(), JSON_THROW_ON_ERROR),
                'cancelled_by' => $item->cancellation?->by->value,
                'cancelled_at' => Timestamp::ofNullable($item->cancellation?->at),
                'cancellation_keeps_value' => $item->cancellation?->keepsValue,
            ];
        }

        if ($items !== []) {
            $this->db->connection()->table(self::ITEMS)->upsert($items, ['item_id'], array_keys(array_diff_key($items[0], array_flip(['item_id', 'clinic_id', 'plan_id']))));
        }

        $executions = [];

        foreach ($plan->executions() as $position => $execution) {
            $executions[] = [
                'execution_id' => $execution->id->value,
                'position' => $position,
                'clinic_id' => $plan->clinicId()->value,
                'plan_id' => $plan->id()->value,
                'item_id' => $execution->itemId->value,
                'performed_on' => $execution->performedOn->format('Y-m-d'),
                'professional_id' => $execution->professionalId->value,
                'recorded_by' => $execution->recordedBy->value,
                'recorded_at' => Timestamp::of($execution->recordedAt),
                'undone_by' => $execution->undoneBy?->value,
                'undone_at' => Timestamp::ofNullable($execution->undoneAt),
            ];
        }

        if ($executions !== []) {
            $this->db->connection()->table(self::EXECUTIONS)->upsert($executions, ['execution_id'], ['undone_by', 'undone_at']);
        }

        $plan->markPersisted();
    }

    public function ofPatient(Uuid $patientId): array
    {
        $rows = $this->db->connection()->table(self::PLANS)
            ->where('patient_id', $patientId->value)
            ->where('status', '<>', PlanStatus::Discarded->value)
            ->orderByDesc('number_year')
            ->orderByDesc('number_sequence')
            ->get();

        $ids = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $ids[] = (string) $row->plan_id;
        }

        $items = $this->itemsOf($ids);
        $executions = $this->executionsOf($ids);
        $plans = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $plans[] = $this->restore($row, $items[(string) $row->plan_id] ?? [], $executions[(string) $row->plan_id] ?? []);
        }

        return $plans;
    }

    public function nextNumber(Uuid $clinicId, int $year): PlanNumber
    {
        $row = $this->db->connection()->selectOne(
            'INSERT INTO treatment.plan_numbers (clinic_id, year, last_sequence) VALUES (?, ?, 1)
             ON CONFLICT (clinic_id, year) DO UPDATE SET last_sequence = treatment.plan_numbers.last_sequence + 1
             RETURNING last_sequence',
            [$clinicId->value, $year],
        );

        /** @var stdClass $row */
        return new PlanNumber($year, (int) $row->last_sequence);
    }

    /**
     * @param  list<string>  $planIds
     * @return array<string, list<PlanItem>> plan id => items in order
     */
    private function itemsOf(array $planIds): array
    {
        if ($planIds === []) {
            return [];
        }

        $rows = $this->db->connection()->table(self::ITEMS)
            ->whereIn('plan_id', $planIds)
            ->orderBy('plan_id')
            ->orderBy('position')
            ->get();

        $items = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            /** @var list<int> $teeth */
            $teeth = json_decode((string) $row->teeth, true, 2, JSON_THROW_ON_ERROR);
            /** @var list<string> $faces */
            $faces = json_decode((string) $row->faces, true, 2, JSON_THROW_ON_ERROR);
            $items[(string) $row->plan_id][] = new PlanItem(
                new Uuid((string) $row->item_id),
                new Uuid((string) $row->procedure_id),
                PlanText::description((string) $row->description),
                new UnitPrice((int) $row->unit_price_cents),
                new Quantity((int) $row->quantity),
                ToothSelection::of($teeth, $row->region === null ? null : (string) $row->region, $faces),
                $row->cancelled_at === null ? null : new ItemCancellation(
                    new Uuid((string) $row->cancelled_by),
                    Timestamp::parse((string) $row->cancelled_at),
                    (bool) $row->cancellation_keeps_value,
                ),
            );
        }

        return $items;
    }

    /**
     * @param  list<string>  $planIds
     * @return array<string, list<ItemExecution>> plan id => executions in the order recorded
     */
    private function executionsOf(array $planIds): array
    {
        if ($planIds === []) {
            return [];
        }

        $rows = $this->db->connection()->table(self::EXECUTIONS)
            ->whereIn('plan_id', $planIds)
            ->orderBy('position')
            ->get();

        $executions = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $executions[(string) $row->plan_id][] = new ItemExecution(
                new Uuid((string) $row->execution_id),
                new Uuid((string) $row->item_id),
                $this->date((string) $row->performed_on),
                new Uuid((string) $row->professional_id),
                new Uuid((string) $row->recorded_by),
                Timestamp::parse((string) $row->recorded_at),
                $row->undone_by === null ? null : new Uuid((string) $row->undone_by),
                Timestamp::parseNullable($row->undone_at === null ? null : (string) $row->undone_at),
            );
        }

        return $executions;
    }

    private function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->clock->timeZone());

        if ($date === false) {
            throw new UnexpectedValueException("Invalid date {$value}.");
        }

        return $date;
    }

    /**
     * @param  list<PlanItem>  $items
     * @param  list<ItemExecution>  $executions
     */
    private function restore(stdClass $row, array $items, array $executions): TreatmentPlan
    {
        $date = $this->date((string) $row->plan_date);

        return TreatmentPlan::restore(
            new Uuid((string) $row->plan_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            new PlanNumber((int) $row->number_year, (int) $row->number_sequence),
            new PlanTerms(
                new Uuid((string) $row->responsible_id),
                new Uuid((string) $row->price_table_id),
                $date,
                PlanText::notes($row->notes === null ? null : (string) $row->notes),
                (int) $row->validity_days,
                Discount::of($row->discount_kind === null ? null : (string) $row->discount_kind, $row->discount_value === null ? null : (int) $row->discount_value),
            ),
            $items,
            PlanStatus::from((string) $row->status),
            PlanText::reason($row->refusal_reason === null ? null : (string) $row->refusal_reason),
            $row->closed_by === null ? null : new Uuid((string) $row->closed_by),
            Timestamp::parseNullable($row->closed_at === null ? null : (string) $row->closed_at),
            $row->approved_at === null ? null : new PlanApproval(
                new Uuid((string) $row->approved_by),
                Timestamp::parse((string) $row->approved_at),
                (string) $row->payment_method,
                (int) $row->installments_count,
                (bool) $row->down_payment,
            ),
            $row->frozen_discount_cents === null ? null : new Money((int) $row->frozen_discount_cents),
            $executions,
            PlanText::reason($row->closure_reason === null ? null : (string) $row->closure_reason),
            $row->refund_cents === null ? null : new PlanRefund(
                new Money((int) $row->refund_cents),
                $row->refund_on === null ? null : $this->date((string) $row->refund_on),
                $row->refund_method === null ? null : (string) $row->refund_method,
                new Money((int) $row->retained_cents),
                PlanText::reason($row->retention_reason === null ? null : (string) $row->retention_reason),
            ),
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
            new Uuid((string) $row->updated_by),
            Timestamp::parse((string) $row->updated_at),
            (int) $row->version,
        );
    }
}
