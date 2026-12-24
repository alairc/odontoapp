<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only of a new anamnesis link: whether to e-mail it (RN-PRO-018). */
class AnamnesisLinkRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['send_email' => ['nullable', 'boolean']];
    }
}
