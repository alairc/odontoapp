<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only of a new exam request (requester_id, date, exam_ids, note): the
 * rules of RN-PRO-021 are checked by the use case, all at once (RN-GER-008).
 */
final class ExamRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'requester_id' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'string', 'max:30'],
            'exam_ids' => ['nullable', 'array', 'list', 'max:100'],
            'exam_ids.*' => ['string', 'max:100'],
            'note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function text(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : null;
    }

    /**
     * @return list<string>|null
     */
    public function examIds(): ?array
    {
        $value = $this->input('exam_ids');

        return is_array($value) ? array_values(array_map(strval(...), $value)) : null;
    }
}
