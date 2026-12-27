<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionInput;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionItemInput;

/**
 * Shape only of a prescription draft (professional_id, items with medication,
 * concentration, presentation, posology and use, guidance and, to change
 * one, version): the rules of RN-PRO-042 are checked by the use case, all at
 * once (RN-GER-008).
 */
final class PrescriptionRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['sometimes', 'integer', 'min:1'],
            'professional_id' => ['nullable', 'string', 'max:100'],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*' => ['array'],
            'items.*.medication' => ['nullable', 'string', 'max:2000'],
            'items.*.concentration' => ['nullable', 'string', 'max:2000'],
            'items.*.presentation' => ['nullable', 'string', 'max:2000'],
            'items.*.posology' => ['nullable', 'string', 'max:5000'],
            'items.*.use' => ['nullable', 'string', 'max:30'],
            'guidance' => ['nullable', 'string', 'max:10000'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function prescription(): PrescriptionInput
    {
        $text = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $items = [];

        foreach (array_values((array) $this->input('items', [])) as $item) {
            $item = (array) $item;
            $items[] = new PrescriptionItemInput(
                $text($item['medication'] ?? null),
                $text($item['concentration'] ?? null),
                $text($item['presentation'] ?? null),
                $text($item['posology'] ?? null),
                $text($item['use'] ?? null),
            );
        }

        return new PrescriptionInput($text($this->input('professional_id')), $items, $text($this->input('guidance')));
    }
}
