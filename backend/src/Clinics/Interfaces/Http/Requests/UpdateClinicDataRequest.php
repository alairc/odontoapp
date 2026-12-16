<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the clinic rules (RN-IAM-007, RN-ASS-029, RN-GER-003) are checked by the domain, all at once. */
final class UpdateClinicDataRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'trade_name' => ['required', 'string', 'max:300'],
            'commercial_phone' => ['required', 'string', 'max:30'],
            'time_zone' => ['required', 'string', 'max:64'],
            'commercial_address' => ['required', 'array:cep,street,number,complement,district,city,state'],
            'commercial_address.*' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
     */
    public function commercialAddress(): array
    {
        $field = fn (string $key): string => $this->string("commercial_address.{$key}")->toString();

        return [
            'cep' => $field('cep'),
            'street' => $field('street'),
            'number' => $field('number'),
            'complement' => $this->filled('commercial_address.complement') ? $field('complement') : null,
            'district' => $field('district'),
            'city' => $field('city'),
            'state' => $field('state'),
        ];
    }
}
