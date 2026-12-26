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
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanStatus;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanTerms;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Discount;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanApproval;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanNumber;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Quantity;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;
use OdontoApp\TreatmentPlans\Domain\ValueObject\UnitPrice;
use stdClass;
use UnexpectedValueException;

/**
 * treatment.plans and treatment.plan_items under RLS: a plan of another
 * clinic is never found (ADR-0004), nor a discarded one. The items of a plan
 * are rewritten on each save, in the order typed.
 */
final readonly class PostgresTreatmentPlanRepository implements TreatmentPlanRepository
{
    public const string PLANS = 'treatment.plans';

    public const string ITEMS = 'treatment.plan_items';

    public const string NUMBERS = 'treatment.plan_numbers';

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

        return $this->restore($row, $this->itemsOf([$id->value])[$id->value] ?? []);
    }

    public function save(TreatmentPlan $plan): void
    {
        $terms = $plan->terms();
        $approval = $plan->approval();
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

            $this->db->connection()->table(self::ITEMS)->where('plan_id', $plan->id()->value)->delete();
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
            ];
        }

        if ($items !== []) {
            $this->db->connection()->table(self::ITEMS)->insert($items);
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
        $plans = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $plans[] = $this->restore($row, $items[(string) $row->plan_id] ?? []);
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
            );
        }

        return $items;
    }

    /**
     * @param  list<PlanItem>  $items
     */
    private function restore(stdClass $row, array $items): TreatmentPlan
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $row->plan_date, $this->clock->timeZone());

        if ($date === false) {
            throw new UnexpectedValueException("Invalid plan date {$row->plan_date}.");
        }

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
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
            new Uuid((string) $row->updated_by),
            Timestamp::parse((string) $row->updated_at),
            (int) $row->version,
        );
    }
}
