<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\TreatmentPlans\Application\Plans\CancellationInput;

/** The cancellation of an approved plan (RN-PLA-040, RN-PLA-041): reason, refund and retention. */
final class CancellationRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:5000'],
            'refund_cents' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'refunded_on' => ['nullable', 'string', 'max:20'],
            'refund_method' => ['nullable', 'string', 'max:50'],
            'retained_cents' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'retention_reason' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toInput(): CancellationInput
    {
        return new CancellationInput(
            $this->integer('version'),
            $this->text('reason'),
            $this->filled('refund_cents') ? $this->integer('refund_cents') : null,
            $this->text('refunded_on'),
            $this->text('refund_method'),
            $this->filled('retained_cents') ? $this->integer('retained_cents') : null,
            $this->text('retention_reason'),
        );
    }

    private function text(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : null;
    }
}
