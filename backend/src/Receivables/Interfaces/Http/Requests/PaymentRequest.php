<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Receivables\Application\Payments\PaymentInput;

/**
 * Shape only of a payment (paid_on, payment_method, amount_cents): the rules
 * of RN-FIN-010 and RN-FIN-013 are checked by the use case, all at once
 * (RN-GER-008).
 */
final class PaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'paid_on' => ['nullable', 'string', 'max:30'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'amount_cents' => ['nullable', 'integer'],
        ];
    }

    public function payment(): PaymentInput
    {
        $text = fn (string $key): ?string => is_string($this->input($key)) ? $this->input($key) : null;
        $amount = $this->input('amount_cents');

        return new PaymentInput(
            $text('paid_on'),
            $text('payment_method'),
            is_int($amount) ? $amount : (is_string($amount) && preg_match('/^-?\d{1,15}$/', $amount) === 1 ? (int) $amount : null),
        );
    }
}
