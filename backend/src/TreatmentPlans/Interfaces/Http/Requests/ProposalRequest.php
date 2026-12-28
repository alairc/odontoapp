<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only of the installment proposal: installments_count, first_due_date and payment_method, in the query. */
final class ProposalRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'installments_count' => ['nullable', 'integer'],
            'first_due_date' => ['nullable', 'string', 'max:30'],
            'payment_method' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function count(): ?int
    {
        return ApprovalRequest::number($this->input('installments_count'));
    }

    public function firstDueDate(): ?string
    {
        $value = $this->input('first_due_date');

        return is_string($value) ? $value : null;
    }

    public function paymentMethod(): ?string
    {
        $value = $this->input('payment_method');

        return is_string($value) ? $value : null;
    }
}
