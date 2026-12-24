<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The invitation token travels in the body, not in the URL, so it stays out of
 * access logs and is never taken for a resource ID (ADR-0004 §5).
 */
final class InvitationTokenRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:100'],
        ];
    }
}
