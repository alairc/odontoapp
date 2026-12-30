<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\Subscriptions\Application\RequestSignup\RequestSignupCommand;

/** Shape only: what is missing or wrong is told by the domain, every field at once (CA-ASS-011). */
final class SignupRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:300'];
        $address = ['nullable', 'array:cep,street,number,complement,district,city,state'];

        return [
            'plan_id' => $text,
            'contractor_type' => $text,
            'legal_name' => $text,
            'document' => $text,
            'municipal_registration' => $text,
            'trade_name' => $text,
            'commercial_phone' => $text,
            'invoice_email' => $text,
            'fiscal_address' => $address,
            'fiscal_address.*' => $text,
            'commercial_address' => $address,
            'commercial_address.*' => $text,
            'titular' => ['nullable', 'array:name,email,mobile'],
            'titular.*' => $text,
            'terms_version' => $text,
            'privacy_version' => $text,
            'captcha' => ['nullable', 'array:challenge,solution'],
            'captcha.*' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function command(): RequestSignupCommand
    {
        return new RequestSignupCommand(
            $this->text('plan_id'),
            new ContractorData($this->text('contractor_type'), $this->text('legal_name'), $this->text('document'), $this->optional('municipal_registration')),
            new ProfileData($this->text('trade_name'), $this->text('commercial_phone'), $this->address('fiscal_address'), $this->address('commercial_address'), $this->text('invoice_email'), null),
            $this->text('titular.name'),
            $this->text('titular.email'),
            $this->text('titular.mobile'),
            $this->text('terms_version'),
            $this->text('privacy_version'),
            $this->optional('captcha.challenge'),
            $this->optional('captcha.solution'),
            (string) $this->ip(),
        );
    }

    private function text(string $key): string
    {
        return $this->string($key)->toString();
    }

    private function optional(string $key): ?string
    {
        return $this->filled($key) ? $this->text($key) : null;
    }

    /**
     * @return array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}
     */
    private function address(string $key): array
    {
        return [
            'cep' => $this->text("{$key}.cep"),
            'street' => $this->text("{$key}.street"),
            'number' => $this->text("{$key}.number"),
            'complement' => $this->optional("{$key}.complement"),
            'district' => $this->text("{$key}.district"),
            'city' => $this->text("{$key}.city"),
            'state' => $this->text("{$key}.state"),
        ];
    }
}
