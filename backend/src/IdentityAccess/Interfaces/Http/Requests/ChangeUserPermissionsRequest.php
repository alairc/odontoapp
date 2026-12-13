<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Every key the user holds after the change; an empty list revokes all. Unknown keys are the use case's. */
final class ChangeUserPermissionsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array', 'max:200'],
            'permissions.*' => ['string', 'max:100'],
        ];
    }
}
