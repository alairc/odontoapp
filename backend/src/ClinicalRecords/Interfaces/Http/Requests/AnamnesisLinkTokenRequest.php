<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

/**
 * The token of an anamnesis link, with the answers when the patient sends
 * them. A missing or malformed token is answered by the use case as an
 * expired link, so this checks only the shape.
 */
class AnamnesisLinkTokenRequest extends AnamnesisRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'token' => ['nullable', 'string', 'max:100']];
    }

    public function token(): string
    {
        $token = $this->input('token');

        return is_string($token) ? $token : '';
    }
}
