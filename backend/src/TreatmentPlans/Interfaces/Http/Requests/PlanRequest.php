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
            ...self::itemRules(),
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function plan(): PlanInput
    {
        $text = self::text(...);
        $number = self::number(...);
        $items = self::items($this->input('items', []));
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

    /**
     * The items typed, for the budget and for an amendment.
     *
     * @return list<PlanItemInput>
     */
    public static function items(mixed $typed): array
    {
        $list = static fn (mixed $value): array => is_array($value) ? array_values($value) : [];
        $items = [];

        foreach (array_values((array) $typed) as $item) {
            $item = (array) $item;
            $items[] = new PlanItemInput(
                self::text($item['id'] ?? null),
                self::text($item['procedure_id'] ?? null),
                self::text($item['description'] ?? null),
                self::number($item['unit_price_cents'] ?? null),
                self::number($item['quantity'] ?? null),
                $list($item['teeth'] ?? null),
                self::text($item['region'] ?? null),
                $list($item['faces'] ?? null),
            );
        }

        return $items;
    }

    /**
     * The shape rules of the items, shared with the amendment.
     *
     * @return array<string, list<string>>
     */
    public static function itemRules(): array
    {
        return [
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

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function number(mixed $value): ?int
    {
        return is_int($value) ? $value : (is_string($value) && preg_match('/^-?\d{1,15}$/', $value) === 1 ? (int) $value : null);
    }
}
