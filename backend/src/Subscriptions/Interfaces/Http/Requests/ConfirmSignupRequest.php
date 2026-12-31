<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmSignupRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['signup_id' => ['required', 'uuid'], 'token' => ['required', 'string', 'max:100']];
    }
}
