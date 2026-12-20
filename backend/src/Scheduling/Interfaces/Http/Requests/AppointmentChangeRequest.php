<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape of a change to an appointment: the fields of the change plus the
 * version the user saw (409 when someone saved first). The rules are checked
 * by the application and the domain.
 */
abstract class AppointmentChangeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    final public function rules(): array
    {
        return ['version' => ['required', 'integer', 'min:1'], ...$this->changeRules()];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function optionalText(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, list<string>>
     */
    abstract protected function changeRules(): array;
}
