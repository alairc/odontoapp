<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Receivables\Application\Payments\RescheduleInput;

/**
 * Shape only of a change to an installment (version, due_date,
 * payment_method; a field left out keeps its value): RN-FIN-007 is checked by
 * the use case.
 */
final class RescheduleRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'due_date' => ['sometimes', 'string', 'max:30'],
            'payment_method' => ['sometimes', 'string', 'max:30'],
        ];
    }

    public function change(): RescheduleInput
    {
        $text = fn (string $key): ?string => is_string($this->input($key)) ? $this->input($key) : null;

        return new RescheduleInput($this->integer('version'), $text('due_date'), $text('payment_method'));
    }
}
