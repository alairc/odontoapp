<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\TreatmentPlans\Application\Plans\AmendmentInput;

/**
 * Shape only of an amendment (RN-PLA-033): the version, the items as they
 * become, in the budget's shape, and new_installment {due_date,
 * payment_method}. The rules are checked by the use case, all at once.
 */
final class AmendmentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            ...PlanRequest::itemRules(),
            'items' => ['required', 'array', 'max:200'],
            'new_installment' => ['nullable', 'array'],
            'new_installment.due_date' => ['nullable', 'string', 'max:20'],
            'new_installment.payment_method' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function toInput(): AmendmentInput
    {
        $installment = (array) $this->input('new_installment', []);
        $text = static fn (mixed $value): ?string => is_string($value) ? $value : null;

        return new AmendmentInput(
            $this->integer('version'),
            PlanRequest::items($this->input('items', [])),
            $text($installment['due_date'] ?? null),
            $text($installment['payment_method'] ?? null),
        );
    }
}
