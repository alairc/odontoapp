<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape of a login (ADR-0002 §2); the rules of RN-IAM-017 are in the LogIn use case. */
final class LoginRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:1000'],
            'captcha' => ['nullable', 'array'],
            'captcha.challenge' => ['required_with:captcha', 'string', 'max:300'],
            'captcha.solution' => ['required_with:captcha', 'string', 'max:32'],
        ];
    }
}
