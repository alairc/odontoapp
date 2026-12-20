<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the rules of a clinic holiday (RN-AGE-040) are checked by the domain, all at once. */
final class ClinicHolidayRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'string', 'max:30'],
            'to' => ['nullable', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:2000'],
            'blocks_agenda' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array{from: string|null, to: string|null, name: string|null, blocks_agenda: bool}
     */
    public function holiday(): array
    {
        $text = fn (string $key): ?string => is_string($this->input($key)) ? $this->input($key) : null;

        return ['from' => $text('from'), 'to' => $text('to'), 'name' => $text('name'), 'blocks_agenda' => $this->boolean('blocks_agenda')];
    }
}
