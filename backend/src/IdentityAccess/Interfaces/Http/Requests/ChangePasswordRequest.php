<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the password rules (RN-IAM-012) are checked by the use case, all at once. */
final class ChangePasswordRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:1000'],
            'password' => ['required', 'string', 'max:1000'],
            'password_confirmation' => ['required', 'string', 'max:1000'],
        ];
    }
}
