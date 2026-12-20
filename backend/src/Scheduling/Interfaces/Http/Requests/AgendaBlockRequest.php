<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the rules of a one-off block (RN-AGE-022) are checked by the domain, all at once. */
final class AgendaBlockRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'max:30'],
            'to' => ['nullable', 'string', 'max:30'],
            'start' => ['nullable', 'string', 'max:10'],
            'end' => ['nullable', 'string', 'max:10'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array{from: string|null, to: string|null, start: string|null, end: string|null, reason: string|null}
     */
    public function block(): array
    {
        $text = fn (string $key): ?string => is_string($this->input($key)) ? $this->input($key) : null;

        return ['from' => $text('from'), 'to' => $text('to'), 'start' => $text('start'), 'end' => $text('end'), 'reason' => $text('reason')];
    }
}
