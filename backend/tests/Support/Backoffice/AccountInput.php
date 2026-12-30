<?php

declare(strict_types=1);

namespace Tests\Support\Backoffice;

use OdontoApp\Backoffice\Application\Accounts\CreateAccount;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
use OdontoApp\Clinics\Contracts\Accounts\ProfileData;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Subscriptions\PlanInput;

/**
 * Fictitious accounts as an operator types them in the backoffice: Clínica
 * Sorriso, titular Dra. Maria Teles. Documents by the check digit algorithm.
 */
final class AccountInput
{
    public const string IP = '198.51.100.7';

    /**
     * @param  array<string, mixed>  $overrides  named arguments of ContractorData
     */
    public static function contractor(array $overrides = []): ContractorData
    {
        return new ContractorData(...[
            'type' => 'company',
            'legalName' => 'Clínica Sorriso Exemplo Ltda.',
            'document' => ClinicInput::CNPJ,
            'municipalRegistration' => '1.234.567-8',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides  named arguments of ProfileData
     */
    public static function profile(array $overrides = []): ProfileData
    {
        return new ProfileData(...[
            'tradeName' => 'Clínica Sorriso',
            'commercialPhone' => '(11) 3456-7890',
            'fiscalAddress' => ClinicInput::address(),
            'commercialAddress' => ClinicInput::address(),
            'invoiceEmail' => 'financeiro@sorriso.example',
            'timeZone' => 'America/Sao_Paulo',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides  named arguments of TitularData
     */
    public static function titular(array $overrides = []): TitularData
    {
        return new TitularData(...[
            'email' => IdentityInput::TITULAR_EMAIL,
            'name' => 'Maria Teles',
            'kind' => 'professional',
            'agendaColor' => 'blue',
            'croNumber' => '12345',
            'croState' => 'SP',
            ...$overrides,
        ]);
    }

    /**
     * Creates the account through the backoffice use case, on the backoffice role.
     * Needs an operator logged in (BackofficeFlow::enrolled).
     */
    public static function create(?ContractorData $contractor = null, ?ProfileData $profile = null, ?TitularData $titular = null, ?Uuid $plan = null): Uuid
    {
        $plan ??= PlanInput::any();

        return OnBackofficeRole::run(static fn (): Uuid => app(CreateAccount::class)->handle(
            $contractor ?? self::contractor(),
            $profile ?? self::profile(),
            $titular ?? self::titular(),
            $plan->value,
            self::IP,
        )->clinicId);
    }
}
