<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\ClinicalRecords\Application\Certificates\CertificateInput;

/**
 * Shape only of a certificate draft (professional_id, date, start_time,
 * end_time, leave_days, purpose, other_purpose, cid, cid_consent and, to
 * change one, version): the rules of RN-PRO-043 are checked by the use case,
 * all at once (RN-GER-008).
 */
final class CertificateRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['sometimes', 'integer', 'min:1'],
            'professional_id' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'string', 'max:30'],
            'start_time' => ['nullable', 'string', 'max:30'],
            'end_time' => ['nullable', 'string', 'max:30'],
            'leave_days' => ['nullable', 'integer', 'min:-1000', 'max:1000'],
            'purpose' => ['nullable', 'string', 'max:30'],
            'other_purpose' => ['nullable', 'string', 'max:1000'],
            'cid' => ['nullable', 'string', 'max:30'],
            'cid_consent' => ['nullable', 'boolean'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function certificate(): CertificateInput
    {
        $text = function (string $key): ?string {
            $value = $this->input($key);

            return is_string($value) ? $value : null;
        };

        return new CertificateInput(
            $text('professional_id'),
            $text('date'),
            $text('start_time'),
            $text('end_time'),
            $this->filled('leave_days') ? $this->integer('leave_days') : null,
            $text('purpose'),
            $text('other_purpose'),
            $text('cid'),
            $this->boolean('cid_consent'),
        );
    }
}
