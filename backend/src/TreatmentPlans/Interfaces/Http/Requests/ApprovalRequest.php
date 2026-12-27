<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\TreatmentPlans\Application\Plans\ApprovalInput;

/**
 * Shape only of an approval (version, payment_method, installments_count,
 * first_due_date, installments with amount_cents, due_date and
 * payment_method, down_payment): the rules of PRD-006 §3.1 are checked by
 * the use case, all at once (RN-GER-008).
 */
final class ApprovalRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'installments_count' => ['nullable', 'integer'],
            'first_due_date' => ['nullable', 'string', 'max:30'],
            'installments' => ['nullable', 'array', 'max:100'],
            'installments.*' => ['array'],
            'installments.*.amount_cents' => ['nullable', 'integer'],
            'installments.*.due_date' => ['nullable', 'string', 'max:30'],
            'installments.*.payment_method' => ['nullable', 'string', 'max:30'],
            'down_payment' => ['sometimes', 'boolean'],
        ];
    }

    public function approval(): ApprovalInput
    {
        $text = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $installments = null;

        if (is_array($this->input('installments'))) {
            $installments = [];

            foreach (array_values($this->input('installments')) as $installment) {
                $installment = (array) $installment;
                $installments[] = [
                    'amount_cents' => self::number($installment['amount_cents'] ?? null),
                    'due_date' => $text($installment['due_date'] ?? null),
                    'payment_method' => $text($installment['payment_method'] ?? null),
                ];
            }
        }

        return new ApprovalInput(
            $this->integer('version'),
            $text($this->input('payment_method')),
            self::number($this->input('installments_count')),
            $text($this->input('first_due_date')),
            $installments,
            $this->boolean('down_payment'),
        );
    }

    /** An integer sent as a number or as digits; a form field arrives as a string. */
    public static function number(mixed $value): ?int
    {
        return is_int($value) ? $value : (is_string($value) && preg_match('/^-?\d{1,15}$/', $value) === 1 ? (int) $value : null);
    }
}
