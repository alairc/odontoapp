<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Patients\Domain\ValueObject\PatientData;

/**
 * Shape only: the patient rules (PRD-002 §2.1) are checked by the domain, all at once.
 *
 * @phpstan-import-type PatientInput from PatientData
 */
class PatientRequest extends FormRequest
{
    private const array TEXT_FIELDS = ['cpf', 'birth_date', 'gender', 'marital_status', 'rg', 'profession', 'email', 'mobile', 'phone', 'referral', 'reference_dentist_id', 'price_table_id', 'insurance_card'];

    private const array ADDRESS_FIELDS = ['cep', 'street', 'number', 'complement', 'district', 'city', 'state'];

    private const array GUARDIAN_FIELDS = ['name', 'cpf', 'relationship'];

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = ['name' => ['required', 'string', 'max:300']];

        foreach (self::TEXT_FIELDS as $field) {
            $rules[$field] = ['nullable', 'string', 'max:300'];
        }

        return [
            ...$rules,
            'address' => ['nullable', 'array:'.implode(',', self::ADDRESS_FIELDS)],
            'address.*' => ['nullable', 'string', 'max:300'],
            'guardian' => ['nullable', 'array:'.implode(',', self::GUARDIAN_FIELDS)],
            'guardian.*' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return PatientInput
     */
    public function patientInput(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->toString() : null;
        $group = static function (array $fields, string $parent) use ($text): array {
            $values = [];

            foreach ($fields as $field) {
                $values[$field] = $text("{$parent}.{$field}");
            }

            return $values;
        };

        $input = ['name' => $this->string('name')->toString()];

        foreach (self::TEXT_FIELDS as $field) {
            $input[$field] = $text($field);
        }

        /** @var PatientInput */
        return [
            ...$input,
            'address' => $group(self::ADDRESS_FIELDS, 'address'),
            'guardian' => $group(self::GUARDIAN_FIELDS, 'guardian'),
        ];
    }
}
