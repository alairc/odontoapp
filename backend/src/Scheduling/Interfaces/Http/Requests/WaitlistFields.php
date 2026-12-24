<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape of the preferences of a waiting-list request (RN-AGE-050); the rules are the domain's. */
final class WaitlistFields
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'professional_id' => ['nullable', 'string', 'max:64'],
            'weekdays' => ['sometimes', 'nullable', 'array', 'max:7'],
            'shift' => ['nullable', 'string', 'max:20'],
            'until' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function text(FormRequest $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : null;
    }

    /**
     * @return array{weekdays: mixed, shift: string|null, until: string|null, note: string|null}
     */
    public static function preferences(FormRequest $request): array
    {
        return [
            'weekdays' => $request->input('weekdays') ?? [],
            'shift' => self::text($request, 'shift'),
            'until' => self::text($request, 'until'),
            'note' => self::text($request, 'note'),
        ];
    }
}
