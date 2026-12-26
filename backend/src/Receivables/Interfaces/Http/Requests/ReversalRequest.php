<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The reason of a reversal (RN-FIN-014); required and its length are checked by the use case. */
final class ReversalRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function reason(): ?string
    {
        $reason = $this->input('reason');

        return is_string($reason) ? $reason : null;
    }
}
