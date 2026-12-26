<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The version the user saw, and the date and Professional of a unit done (RN-PLA-014). */
final class ExecutionRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'performed_on' => ['nullable', 'string', 'max:20'],
            'professional_id' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function performedOn(): ?string
    {
        return $this->text('performed_on');
    }

    public function professionalId(): ?string
    {
        return $this->text('professional_id');
    }

    private function text(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : null;
    }
}
