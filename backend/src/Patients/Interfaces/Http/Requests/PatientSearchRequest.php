<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: ?q= (the search, RN-PAC-020) and ?cursor= (the page, ADR-0002 §2). */
final class PatientSearchRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:300'],
            'cursor' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function term(): string
    {
        return $this->string('q')->toString();
    }

    public function cursor(): ?string
    {
        return $this->filled('cursor') ? $this->string('cursor')->toString() : null;
    }
}
