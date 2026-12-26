<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\TreatmentPlans\Application\Plans\PlanInput;
use OdontoApp\TreatmentPlans\Application\Plans\PlanItemInput;

/**
 * Shape only of a budget (responsible_id, price_table_id, plan_date, notes,
 * validity_days, discount {kind, value}, items with id or procedure_id,
 * description, unit_price_cents, quantity, teeth, region and faces, and, to
 * change one, version): the rules of PRD-006 §2 are checked by the use case,
 * all at once (RN-GER-008).
 */
final class PlanRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['sometimes', 'integer', 'min:1'],
            'responsible_id' => ['nullable', 'string', 'max:100'],
            'price_table_id' => ['nullable', 'string', 'max:100'],
            'plan_date' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'validity_days' => ['nullable', 'integer'],
            'discount' => ['nullable', 'array'],
            'discount.kind' => ['nullable', 'string', 'max:30'],
            'discount.value' => ['nullable', 'integer'],
            'items' => ['nullable', 'array', 'max:200'],
            'items.*' => ['array'],
            'items.*.id' => ['nullable', 'string', 'max:100'],
            'items.*.procedure_id' => ['nullable', 'string', 'max:100'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.unit_price_cents' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'integer'],
            'items.*.teeth' => ['nullable', 'array', 'max:52'],
            'items.*.region' => ['nullable', 'string', 'max:30'],
            'items.*.faces' => ['nullable', 'array', 'max:10'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function plan(): PlanInput
    {
        $text = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $number = static fn (mixed $value): ?int => is_int($value) ? $value : (is_string($value) && preg_match('/^-?\d{1,15}$/', $value) === 1 ? (int) $value : null);
        $list = static fn (mixed $value): array => is_array($value) ? array_values($value) : [];
        $items = [];

        foreach (array_values((array) $this->input('items', [])) as $item) {
            $item = (array) $item;
            $items[] = new PlanItemInput(
                $text($item['id'] ?? null),
                $text($item['procedure_id'] ?? null),
                $text($item['description'] ?? null),
                $number($item['unit_price_cents'] ?? null),
                $number($item['quantity'] ?? null),
                $list($item['teeth'] ?? null),
                $text($item['region'] ?? null),
                $list($item['faces'] ?? null),
            );
        }

        $discount = (array) $this->input('discount', []);

        return new PlanInput(
            $text($this->input('responsible_id')),
            $text($this->input('price_table_id')),
            $text($this->input('plan_date')),
            $text($this->input('notes')),
            $number($this->input('validity_days')),
            $text($discount['kind'] ?? null),
            $number($discount['value'] ?? null),
            $items,
        );
    }
}
