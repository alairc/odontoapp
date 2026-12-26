<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Whether the invoice of an installment was issued (RN-FIN-012). */
final class InvoiceRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'invoice_issued' => ['required', 'boolean'],
        ];
    }

    public function issued(): bool
    {
        return $this->boolean('invoice_issued');
    }
}
