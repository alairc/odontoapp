<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Catalog\Application\Prices\AdjustmentItemInput;

/**
 * Shape only of an adjustment to confirm (RN-CAT-018): the percentage and the
 * lines of the preview, each with the price it showed and the new one.
 */
final class AdjustmentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'percent' => ['nullable', 'max:20'],
            'items' => ['nullable', 'array'],
            'items.*' => ['array'],
            'items.*.procedure_id' => ['nullable', 'string', 'max:100'],
            'items.*.before_cents' => ['nullable', 'integer'],
            'items.*.after_cents' => ['nullable', 'integer'],
        ];
    }

    /** A percentage typed as text or sent as a JSON number. */
    public static function percentOf(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }

    public function percent(): ?string
    {
        return self::percentOf($this->input('percent'));
    }

    /**
     * @return list<AdjustmentItemInput>
     */
    public function items(): array
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return [];
        }

        return array_values(array_map(static fn (mixed $item): AdjustmentItemInput => new AdjustmentItemInput(
            is_array($item) && is_string($item['procedure_id'] ?? null) ? $item['procedure_id'] : null,
            is_array($item) && is_int($item['before_cents'] ?? null) ? $item['before_cents'] : null,
            is_array($item) && is_int($item['after_cents'] ?? null) ? $item['after_cents'] : null,
        ), $items));
    }
}
