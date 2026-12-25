<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the use case checks the paper (RN-PRO-045, D-085). */
final class ChangeDocumentPaperSizeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'paper_size' => ['required', 'string', 'max:10'],
        ];
    }
}
