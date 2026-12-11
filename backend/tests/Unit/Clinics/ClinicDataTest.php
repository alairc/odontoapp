<?php

declare(strict_types=1);

use OdontoApp\Clinics\Domain\ContractorType;
use OdontoApp\Clinics\Domain\ValueObject\Address;
use OdontoApp\Clinics\Domain\ValueObject\ClinicProfile;
use OdontoApp\Clinics\Domain\ValueObject\Contractor;
use OdontoApp\Clinics\Domain\ValueObject\FreeText;
use OdontoApp\Clinics\Domain\ValueObject\MunicipalRegistration;
use OdontoApp\Clinics\Domain\ValueObject\StateCode;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Cnpj;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use Tests\Support\Clinics\ClinicInput;

mutates(FreeText::class, StateCode::class, Address::class, MunicipalRegistration::class, Contractor::class, ClinicProfile::class);

/**
 * Runs the factory and returns [code, field] of every violation it reports.
 *
 * @return list<array{string, ?string}>
 */
function clinicViolations(Closure $make): array
{
    try {
        $make();
    } catch (DomainException $error) {
        expect($error->kind)->toBe(ErrorKind::BusinessRule);

        return $error->violations === []
            ? [[$error->errorCode, null]]
            : array_map(static fn (Violation $v): array => [$v->code, $v->field], $error->violations);
    }

    test()->fail('Expected a business rule error.');
}

// Free text -------------------------------------------------------------------

test('RN-ASS-026: typed text is normalized, trimmed and has its repeated spaces removed', function (): void {
    // "Acácias" with the accent typed as a combining mark (NFD) becomes NFC.
    $text = new FreeText("  Rua das  Aca\u{0301}cias \n ", 150);

    expect($text->value)->toBe('Rua das Acácias')
        ->and((string) $text)->toBe('Rua das Acácias');
});

test('RN-ASS-026: blank text is REQUIRED and text over the limit is TOO_LONG', function (): void {
    expect(clinicViolations(fn () => new FreeText("  \t ", 10)))->toBe([['TEXT_REQUIRED', null]])
        ->and(clinicViolations(fn () => new FreeText(str_repeat('á', 11), 10)))->toBe([['TEXT_TOO_LONG', null]])
        ->and((new FreeText(str_repeat('á', 10), 10))->value)->toBe(str_repeat('á', 10))
        ->and(clinicViolations(fn () => new FreeText("\xC3\x28", 10)))->toBe([['TEXT_INVALID', null]]);
});

test('RN-ASS-026: an optional text is null when blank', function (): void {
    expect(FreeText::optional(null, 10))->toBeNull()
        ->and(FreeText::optional('   ', 10))->toBeNull()
        ->and(FreeText::optional(' Sala 2 ', 10)?->value)->toBe('Sala 2');
});

// State and address -----------------------------------------------------------

test('RN-ASS-026: every Brazilian state code is accepted, in any case', function (): void {
    foreach (['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'] as $uf) {
        expect((new StateCode(strtolower($uf)))->value)->toBe($uf);
    }

    expect((string) new StateCode(' sp '))->toBe('SP');
});

test('RN-ASS-026: a state code outside the 27 states is refused', function (string $input): void {
    expect(clinicViolations(fn () => new StateCode($input)))->toBe([['STATE_INVALID', null]]);
})->with(['XX', 'S', 'SPP', '', 'São Paulo', 'S P']);

test('RN-ASS-026: a full address keeps every part, with an optional complement', function (): void {
    $address = Address::fromInput('01310-100', 'Rua das Acácias', '100', '  ', 'Jardim Exemplo', 'São Paulo', 'sp');

    expect($address->cep->value)->toBe('01310100')
        ->and($address->street->value)->toBe('Rua das Acácias')
        ->and($address->number->value)->toBe('100')
        ->and($address->complement)->toBeNull()
        ->and($address->district->value)->toBe('Jardim Exemplo')
        ->and($address->city->value)->toBe('São Paulo')
        ->and($address->state->value)->toBe('SP');
});

test('RN-GER-008: every broken part of an address is reported at once, by field', function (): void {
    expect(clinicViolations(fn () => Address::fromInput('123', '', str_repeat('9', 21), str_repeat('c', 101), ' ', '', 'XX')))->toBe([
        ['CEP_INVALID', 'cep'],
        ['TEXT_REQUIRED', 'street'],
        ['TEXT_TOO_LONG', 'number'],
        ['TEXT_TOO_LONG', 'complement'],
        ['TEXT_REQUIRED', 'district'],
        ['TEXT_REQUIRED', 'city'],
        ['STATE_INVALID', 'state'],
    ]);
});

test('RN-ASS-026: the address limits are 150 (street), 20 (number), 100 (complement, district, city)', function (): void {
    $address = Address::fromInput('01310100', str_repeat('r', 150), str_repeat('9', 20), str_repeat('c', 100), str_repeat('d', 100), str_repeat('m', 100), 'SP');

    expect(mb_strlen($address->street->value))->toBe(150)
        ->and(clinicViolations(fn () => Address::fromInput('01310100', str_repeat('r', 151), '1', null, 'd', 'c', 'SP')))->toBe([['TEXT_TOO_LONG', 'street']])
        ->and(clinicViolations(fn () => Address::fromInput('01310100', 'r', '1', null, str_repeat('d', 101), 'c', 'SP')))->toBe([['TEXT_TOO_LONG', 'district']])
        ->and(clinicViolations(fn () => Address::fromInput('01310100', 'r', '1', null, 'd', str_repeat('c', 101), 'SP')))->toBe([['TEXT_TOO_LONG', 'city']]);
});

// Municipal registration --------------------------------------------------------

test('RN-ASS-027: the municipal registration is kept as typed, in upper case, without check digit', function (string $input, string $value): void {
    expect((new MunicipalRegistration($input))->value)->toBe($value);
})->with([
    'dots and hyphen' => ['1.234.567-8', '1.234.567-8'],
    'letters' => [' ccm 12/345 ', 'CCM 12/345'],
    'one character' => ['7', '7'],
    'thirty characters' => [str_repeat('1', 30), str_repeat('1', 30)],
]);

test('RN-ASS-027: a municipal registration with other symbols, over 30 characters or blank is refused', function (string $input, string $code): void {
    expect(clinicViolations(fn () => new MunicipalRegistration($input)))->toBe([[$code, null]]);
})->with([
    'symbol' => ['123#456', 'MUNICIPAL_REGISTRATION_INVALID'],
    'starts with separator' => ['-123', 'MUNICIPAL_REGISTRATION_INVALID'],
    'ends with separator' => ['123/', 'MUNICIPAL_REGISTRATION_INVALID'],
    'accent' => ['Ç123', 'MUNICIPAL_REGISTRATION_INVALID'],
    'line break' => ["123\n4", 'MUNICIPAL_REGISTRATION_INVALID'],
    'thirty-one characters' => [str_repeat('1', 31), 'MUNICIPAL_REGISTRATION_INVALID'],
    'blank' => ['   ', 'TEXT_REQUIRED'],
]);

// Contractor ------------------------------------------------------------------

test('RN-ASS-025a: a company needs legal name, valid CNPJ and municipal registration (D-011)', function (): void {
    $contractor = Contractor::fromInput('company', ' Clínica  Sorriso Exemplo Ltda. ', ClinicInput::CNPJ, '1.234.567-8');

    expect($contractor->type)->toBe(ContractorType::Company)
        ->and($contractor->legalName)->toBe('Clínica Sorriso Exemplo Ltda.')
        ->and($contractor->document)->toBeInstanceOf(Cnpj::class)
        ->and($contractor->documentNumber())->toBe('11222333000181')
        ->and($contractor->municipalRegistration?->value)->toBe('1.234.567-8');
});

test('RN-ASS-025a: an individual needs full name and valid CPF; the municipal registration is optional (D-013)', function (?string $registration, ?string $kept): void {
    $contractor = Contractor::fromInput('individual', 'Ana Maria Exemplo', ClinicInput::CPF, $registration);

    expect($contractor->type)->toBe(ContractorType::Individual)
        ->and($contractor->legalName)->toBe('Ana Maria Exemplo')
        ->and($contractor->document)->toBeInstanceOf(Cpf::class)
        ->and($contractor->documentNumber())->toBe('52998224725')
        ->and($contractor->municipalRegistration?->value)->toBe($kept);
})->with([
    'without registration' => [null, null],
    'blank registration' => ['  ', null],
    'with registration' => ['ccm 99', 'CCM 99'],
]);

test('RN-GER-008: every broken field of a company is reported at once', function (): void {
    expect(clinicViolations(fn () => Contractor::fromInput('company', '', '11.222.333/0001-82', null)))->toBe([
        ['TEXT_REQUIRED', 'legal_name'],
        ['CNPJ_INVALID', 'document'],
        ['TEXT_REQUIRED', 'municipal_registration'],
    ]);
});

test('RN-ASS-025a: the document must match the contractor type', function (): void {
    expect(clinicViolations(fn () => Contractor::fromInput('company', 'Clínica Exemplo Ltda.', ClinicInput::CPF, '123')))->toBe([['CNPJ_INVALID', 'document']])
        ->and(clinicViolations(fn () => Contractor::fromInput('individual', 'Ana Maria Exemplo', ClinicInput::CNPJ, null)))->toBe([['CPF_INVALID', 'document']]);
});

test('RN-ASS-025a: an individual name follows the person name rules; a company name is free text up to 150', function (): void {
    expect(clinicViolations(fn () => Contractor::fromInput('individual', 'Ana 2 Exemplo', ClinicInput::CPF, null)))->toBe([['PERSON_NAME_INVALID', 'legal_name']])
        ->and(Contractor::fromInput('company', 'Clínica 24 Horas S/A', ClinicInput::CNPJ, '1')->legalName)->toBe('Clínica 24 Horas S/A')
        ->and(clinicViolations(fn () => Contractor::fromInput('company', str_repeat('a', 151), ClinicInput::CNPJ, '1')))->toBe([['TEXT_TOO_LONG', 'legal_name']]);
});

test('RN-ASS-025a: an unknown contractor type is refused before the other fields', function (string $type): void {
    expect(clinicViolations(fn () => Contractor::fromInput($type, '', '', null)))->toBe([['CONTRACTOR_TYPE_INVALID', 'contractor_type']]);
})->with(['', 'COMPANY', 'pj', 'person']);

// Profile ---------------------------------------------------------------------

test('RN-IAM-002: the profile keeps trade name, phone, both addresses, invoice e-mail and the default time zone', function (): void {
    $profile = ClinicProfile::fromInput(
        ' Clínica  Sorriso ',
        '(11) 3456-7890',
        ClinicInput::address(),
        ClinicInput::address(['street' => 'Avenida Central', 'complement' => null]),
        'Financeiro@Sorriso.example',
    );

    expect($profile->tradeName->value)->toBe('Clínica Sorriso')
        ->and($profile->commercialPhone->value)->toBe('1134567890')
        ->and($profile->fiscalAddress->street->value)->toBe('Rua das Acácias')
        ->and($profile->fiscalAddress->complement?->value)->toBe('Sala 2')
        ->and($profile->commercialAddress->street->value)->toBe('Avenida Central')
        ->and($profile->commercialAddress->complement)->toBeNull()
        ->and($profile->invoiceEmail->value)->toBe('financeiro@sorriso.example')
        ->and($profile->timeZone->getName())->toBe('America/Sao_Paulo');
});

test('RN-ASS-029: fiscal and commercial addresses are independent', function (): void {
    $profile = ClinicProfile::fromInput('Clínica', '1134567890', ClinicInput::address(['city' => 'Campinas']), ClinicInput::address(['city' => 'Santos']), 'a@b.example');

    expect($profile->fiscalAddress->city->value)->toBe('Campinas')
        ->and($profile->commercialAddress->city->value)->toBe('Santos');
});

test('RN-IAM-002: the clinic may have its own time zone', function (): void {
    expect(ClinicProfile::fromInput('Clínica', '1134567890', ClinicInput::address(), ClinicInput::address(), 'a@b.example', 'America/Manaus')->timeZone->getName())
        ->toBe('America/Manaus');
});

test('RN-GER-008: every broken field of the profile is reported at once, nested under its address', function (): void {
    expect(clinicViolations(fn () => ClinicProfile::fromInput(
        str_repeat('n', 121),
        '123',
        ClinicInput::address(['cep' => '1']),
        ClinicInput::address(['state' => 'XX', 'city' => '']),
        'not an e-mail',
        'Mars/Olympus',
    )))->toBe([
        ['TEXT_TOO_LONG', 'trade_name'],
        ['PHONE_INVALID', 'commercial_phone'],
        ['CEP_INVALID', 'fiscal_address.cep'],
        ['TEXT_REQUIRED', 'commercial_address.city'],
        ['STATE_INVALID', 'commercial_address.state'],
        ['EMAIL_INVALID', 'invoice_email'],
        ['TIME_ZONE_INVALID', 'time_zone'],
    ]);
});

test('RN-IAM-002: a trade name of 120 characters is accepted', function (): void {
    expect(mb_strlen(ClinicProfile::fromInput(str_repeat('n', 120), '1134567890', ClinicInput::address(), ClinicInput::address(), 'a@b.example')->tradeName->value))->toBe(120);
});
