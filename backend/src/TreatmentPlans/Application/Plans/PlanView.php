<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\TreatmentPlans\Domain\Plans\ItemExecution;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanStatus;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;

/**
 * A plan as the API shows it (PRD-006 §2): number, terms, items with teeth
 * or region, the values in cents (RN-PLA-012), the validity with the
 * "expired" mark of a draft (RN-PLA-026), the refusal or discard, the
 * approval with its payment terms (RN-PLA-021), the execution of each item
 * by unit (RN-PLA-014), the conclusion (RN-PLA-027), the cancellation with
 * refund and retention (RN-PLA-040, RN-PLA-041), and what the user may do
 * with it: may_edit also means may approve or refuse (RN-PLA-025).
 *
 * @phpstan-type ExecutionData array{id: string, performed_on: string, professional_id: string, professional_name: string|null, recorded_by: string, recorded_by_name: string|null, recorded_at: string, undone: bool, undone_by: string|null, undone_by_name: string|null, undone_at: string|null}
 * @phpstan-type PlanItemData array{
 *     id: string,
 *     procedure_id: string,
 *     description: string,
 *     unit_price_cents: int,
 *     quantity: int,
 *     total_cents: int,
 *     teeth: list<int>,
 *     region: string|null,
 *     faces: list<string>,
 *     status: string,
 *     done_units: int,
 *     cancellation: array{by: string, by_name: string|null, at: string, keeps_value: bool}|null,
 *     executions: list<ExecutionData>
 * }
 * @phpstan-type PlanTableData array{id: string, name: string, active: bool, particular: bool}
 * @phpstan-type PlanData array{
 *     id: string,
 *     number: string,
 *     patient_id: string,
 *     status: string,
 *     responsible_id: string,
 *     responsible_name: string|null,
 *     price_table_id: string,
 *     price_table: PlanTableData|null,
 *     plan_date: string,
 *     notes: string|null,
 *     validity_days: int,
 *     valid_until: string,
 *     expired: bool,
 *     discount: array{kind: string, value: int}|null,
 *     subtotal_cents: int,
 *     discount_cents: int,
 *     total_cents: int,
 *     items: list<PlanItemData>,
 *     refusal: array{reason: string|null, by: string, by_name: string|null, at: string}|null,
 *     approval: array{by: string, by_name: string|null, at: string, payment_method: string, installments_count: int, down_payment: bool}|null,
 *     conclusion: array{reason: string|null, by: string, by_name: string|null, at: string}|null,
 *     cancellation: array{reason: string|null, by: string, by_name: string|null, at: string, refund_cents: int, refunded_on: string|null, refund_method: string|null, retained_cents: int, retention_reason: string|null}|null,
 *     created_by: string,
 *     created_by_name: string|null,
 *     created_at: string,
 *     updated_at: string,
 *     may_edit: bool,
 *     may_discard: bool,
 *     may_execute: bool,
 *     may_close: bool,
 *     may_cancel: bool,
 *     may_amend: bool,
 *     version: int
 * }
 */
final class PlanView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @param  PlanTableData|null  $table
     * @param  bool  $mayEdit  whether the user may edit this plan, whatever its status
     * @param  bool  $mayDiscard  whether the user may discard or cancel it, whatever its status
     * @return PlanData
     */
    public static function of(TreatmentPlan $plan, array $names, ?array $table, DateTimeImmutable $now, bool $mayEdit, bool $mayDiscard): array
    {
        $local = static fn (DateTimeImmutable $instant): string => $instant->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM);
        $terms = $plan->terms();
        $closedBy = $plan->closedBy();
        $closedAt = $plan->closedAt();
        $validUntil = $plan->validUntil();
        $discount = $terms->discount;
        $approval = $plan->approval();
        $refund = $plan->refund();

        return [
            'id' => $plan->id()->value,
            'number' => (string) $plan->number(),
            'patient_id' => $plan->patientId()->value,
            'status' => $plan->status()->value,
            'responsible_id' => $terms->responsibleId->value,
            'responsible_name' => $names[$terms->responsibleId->value] ?? null,
            'price_table_id' => $terms->priceTableId->value,
            'price_table' => $table,
            'plan_date' => $terms->planDate->format('Y-m-d'),
            'notes' => $terms->notes?->value,
            'validity_days' => $terms->validityDays,
            'valid_until' => $validUntil->format('Y-m-d'),
            'expired' => $plan->isDraft() && $validUntil->format('Y-m-d') < $now->format('Y-m-d'),
            'discount' => $discount === null ? null : ['kind' => $discount->kind->value, 'value' => $discount->value],
            'subtotal_cents' => $plan->subtotal()->cents,
            'discount_cents' => $plan->discountAmount()->cents,
            'total_cents' => $plan->total()->cents,
            'items' => array_map(static fn (PlanItem $item): array => self::item($plan, $item, $names, $local), $plan->items()),
            'refusal' => $plan->status() !== PlanStatus::Refused || $closedBy === null || $closedAt === null ? null : [
                'reason' => $plan->refusalReason()?->value,
                'by' => $closedBy->value,
                'by_name' => $names[$closedBy->value] ?? null,
                'at' => $local($closedAt),
            ],
            'approval' => $approval === null ? null : [
                'by' => $approval->by->value,
                'by_name' => $names[$approval->by->value] ?? null,
                'at' => $local($approval->at),
                'payment_method' => $approval->paymentMethod,
                'installments_count' => $approval->installmentsCount,
                'down_payment' => $approval->downPayment,
            ],
            'conclusion' => $plan->status() !== PlanStatus::Concluded || $closedBy === null || $closedAt === null ? null : [
                'reason' => $plan->closureReason()?->value,
                'by' => $closedBy->value,
                'by_name' => $names[$closedBy->value] ?? null,
                'at' => $local($closedAt),
            ],
            'cancellation' => $plan->status() !== PlanStatus::Cancelled || $closedBy === null || $closedAt === null || $refund === null ? null : [
                'reason' => $plan->closureReason()?->value,
                'by' => $closedBy->value,
                'by_name' => $names[$closedBy->value] ?? null,
                'at' => $local($closedAt),
                'refund_cents' => $refund->refund->cents,
                'refunded_on' => $refund->refundedOn?->format('Y-m-d'),
                'refund_method' => $refund->method,
                'retained_cents' => $refund->retained->cents,
                'retention_reason' => $refund->retentionReason?->value,
            ],
            'created_by' => $plan->createdBy()->value,
            'created_by_name' => $names[$plan->createdBy()->value] ?? null,
            'created_at' => $local($plan->createdAt()),
            'updated_at' => $local($plan->updatedAt()),
            'may_edit' => $plan->isDraft() && $mayEdit,
            'may_discard' => $plan->isDraft() && $mayDiscard,
            'may_execute' => $plan->isUnderway() && $mayEdit,
            'may_close' => $plan->status() === PlanStatus::Approved && $mayEdit,
            'may_cancel' => $plan->isUnderway() && $mayDiscard,
            'may_amend' => $plan->isUnderway() && $mayEdit,
            'version' => $plan->version(),
        ];
    }

    /**
     * The users a list of plans names: responsible, author, who refused and who approved.
     *
     * @param  list<TreatmentPlan>  $plans
     * @return list<string>
     */
    public static function userIdsOf(array $plans): array
    {
        $ids = [];

        foreach ($plans as $plan) {
            $ids[] = $plan->terms()->responsibleId->value;
            $ids[] = $plan->createdBy()->value;

            if ($plan->closedBy() !== null) {
                $ids[] = $plan->closedBy()->value;
            }

            if ($plan->approval() !== null) {
                $ids[] = $plan->approval()->by->value;
            }

            foreach ($plan->items() as $item) {
                if ($item->cancellation !== null) {
                    $ids[] = $item->cancellation->by->value;
                }
            }

            foreach ($plan->executions() as $execution) {
                $ids[] = $execution->professionalId->value;
                $ids[] = $execution->recordedBy->value;

                if ($execution->undoneBy !== null) {
                    $ids[] = $execution->undoneBy->value;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, string>  $names
     * @param  callable(DateTimeImmutable): string  $local
     * @return PlanItemData
     */
    private static function item(TreatmentPlan $plan, PlanItem $item, array $names, callable $local): array
    {
        $cancellation = $item->cancellation;
        $executions = array_values(array_filter($plan->executions(), static fn (ItemExecution $execution): bool => $execution->itemId->equals($item->id)));

        return [
            'id' => $item->id->value,
            'procedure_id' => $item->procedureId->value,
            'description' => $item->description->value,
            'unit_price_cents' => $item->unitPrice->amount->cents,
            'quantity' => $item->quantity->value,
            'total_cents' => $item->total()->cents,
            'teeth' => $item->place->teeth,
            'region' => $item->place->region?->value,
            'faces' => $item->place->faceCodes(),
            'status' => $plan->itemStatus($item)->value,
            'done_units' => $plan->doneUnits($item),
            'cancellation' => $cancellation === null ? null : [
                'by' => $cancellation->by->value,
                'by_name' => $names[$cancellation->by->value] ?? null,
                'at' => $local($cancellation->at),
                'keeps_value' => $cancellation->keepsValue,
            ],
            'executions' => array_map(static fn (ItemExecution $execution): array => [
                'id' => $execution->id->value,
                'performed_on' => $execution->performedOn->format('Y-m-d'),
                'professional_id' => $execution->professionalId->value,
                'professional_name' => $names[$execution->professionalId->value] ?? null,
                'recorded_by' => $execution->recordedBy->value,
                'recorded_by_name' => $names[$execution->recordedBy->value] ?? null,
                'recorded_at' => $local($execution->recordedAt),
                'undone' => $execution->isUndone(),
                'undone_by' => $execution->undoneBy?->value,
                'undone_by_name' => $execution->undoneBy === null ? null : $names[$execution->undoneBy->value] ?? null,
                'undone_at' => $execution->undoneAt === null ? null : $local($execution->undoneAt),
            ], $executions),
        ];
    }
}
