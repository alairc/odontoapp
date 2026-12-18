<?php

declare(strict_types=1);

use OdontoApp\Patients\Domain\Gender;
use OdontoApp\Patients\Domain\MaritalStatus;
use OdontoApp\Patients\Domain\ValueObject\BirthDate;
use OdontoApp\Patients\Domain\ValueObject\LegalGuardian;
use OdontoApp\Patients\Domain\ValueObject\PatientAddress;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Patients\Domain\ValueObject\PatientName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Cpf;

/*
 * The patient's record as typed (PRD-002 §2.1): only the name is required, every
 * other field is validated when given, and all broken fields come back at once.
 */

mutates(PatientData::class, PatientName::class, BirthDate::class, PatientAddress::class, LegalGuardian::class);

beforeEach(function (): void {
    $this->today = new DateTimeImmutable('2026-12-18');
    $this->violations = function (array $input): array {
        try {
            PatientData::fromInput($input, $this->today);
        } catch (DomainException $error) {
            return array_map(static fn ($violation): array => [$violation->field, $violation->code], $error->violations);
        }

        throw new RuntimeException('The input was accepted.');
    };
});

test('RN-PAC-002: a patient with only the name is valid; every other field stays empty', function (): void {
    $data = PatientData::fromInput(['name' => 'Ana Maria'], $this->today);

    expect($data->name->value)->toBe('Ana Maria')
        ->and($data->cpf)->toBeNull()
        ->and($data->birthDate)->toBeNull()
        ->and($data->mobile)->toBeNull()
        ->and($data->address->cep)->toBeNull()
        ->and($data->guardian)->toBeNull()
        ->and($data->ageOn($this->today))->toBeNull();
});

test('RN-PAC-001: the name has 5 to 150 characters (CA-PAC-001)', function (string $name, string $code): void {
    expect(($this->violations)(['name' => $name]))->toBe([['name', $code]]);
})->with([
    'short' => ['Ana', 'NAME_TOO_SHORT'],
    'four letters' => ['Anaí', 'NAME_TOO_SHORT'],
    'blank' => ['   ', 'PERSON_NAME_REQUIRED'],
    'too long' => [str_repeat('a', 151), 'PERSON_NAME_TOO_LONG'],
]);

test('RN-PAC-001: a name of exactly 5 and of 150 characters is accepted', function (): void {
    expect(PatientData::fromInput(['name' => 'Ana M'], $this->today)->name->value)->toBe('Ana M')
        ->and(mb_strlen(PatientData::fromInput(['name' => str_repeat('a', 150)], $this->today)->name->value))->toBe(150);
});

test('RN-PAC-003: the CPF is valid and kept as digits (CA-PAC-002)', function (): void {
    expect(PatientData::fromInput(['name' => 'Ana Maria', 'cpf' => '529.982.247-25'], $this->today)->cpf?->value)->toBe('52998224725')
        ->and(($this->violations)(['name' => 'Ana Maria', 'cpf' => '111.111.111-11']))->toBe([['cpf', 'CPF_INVALID']]);
});

test('RN-PAC-004: mobile and phone are kept as digits; the mobile has 11 digits', function (): void {
    $data = PatientData::fromInput(['name' => 'Ana Maria', 'mobile' => '(11) 98765-4321', 'phone' => '(11) 3456-7890'], $this->today);

    expect($data->mobile?->value)->toBe('11987654321')
        ->and($data->phone?->value)->toBe('1134567890')
        ->and(($this->violations)(['name' => 'Ana Maria', 'mobile' => '(11) 3456-7890']))->toBe([['mobile', 'MOBILE_INVALID']])
        ->and(($this->violations)(['name' => 'Ana Maria', 'phone' => '12345']))->toBe([['phone', 'PHONE_INVALID']]);
});

test('RN-PAC-005: the CEP is kept as 8 digits', function (): void {
    expect(PatientData::fromInput(['name' => 'Ana Maria', 'address' => ['cep' => '01310-100']], $this->today)->address->cep?->value)->toBe('01310100')
        ->and(($this->violations)(['name' => 'Ana Maria', 'address' => ['cep' => '123']]))->toBe([['address.cep', 'CEP_INVALID']]);
});

test('RN-PAC-006: the age comes from the birth date and the clinic\'s today', function (string $birth, int $age): void {
    expect(PatientData::fromInput(['name' => 'Ana Maria', 'birth_date' => $birth], $this->today)->ageOn($this->today))->toBe($age);
})->with([
    'birthday today' => ['1990-12-18', 36],
    'birthday tomorrow' => ['1990-12-19', 35],
    'born today' => ['2026-12-18', 0],
    'early in the year' => ['2000-01-01', 26],
]);

test('RN-PAC-006: a birth date in the future or not a calendar date is refused', function (string $birth, string $code): void {
    expect(($this->violations)(['name' => 'Ana Maria', 'birth_date' => $birth]))->toBe([['birth_date', $code]]);
})->with([
    'tomorrow' => ['2026-12-19', 'BIRTH_DATE_IN_FUTURE'],
    'february 30' => ['2020-02-30', 'BIRTH_DATE_INVALID'],
    'other format' => ['18/12/2000', 'BIRTH_DATE_INVALID'],
]);

test('RN-PAC-006: a leap-day birthday counts the year on March 1st of a common year', function (): void {
    $birth = new BirthDate('2008-02-29', new DateTimeImmutable('2026-12-18'));

    expect($birth->ageOn(new DateTimeImmutable('2026-02-28')))->toBe(17)
        ->and($birth->ageOn(new DateTimeImmutable('2026-03-01')))->toBe(18);
});

test('RN-PAC-007: gender and marital status come from the lists, both optional', function (): void {
    $data = PatientData::fromInput(['name' => 'Ana Maria', 'gender' => 'not_informed', 'marital_status' => 'stable_union'], $this->today);

    expect($data->gender)->toBe(Gender::NotInformed)
        ->and($data->maritalStatus)->toBe(MaritalStatus::StableUnion)
        ->and(($this->violations)(['name' => 'Ana Maria', 'gender' => 'm', 'marital_status' => '2']))
        ->toBe([['gender', 'GENDER_INVALID'], ['marital_status', 'MARITAL_STATUS_INVALID']]);
});

test('RN-PAC-010: text fields respect their limits', function (string $field, int $max): void {
    $input = fn (int $length): array => str_starts_with($field, 'address.')
        ? ['name' => 'Ana Maria', 'address' => [substr($field, 8) => str_repeat('a', $length)]]
        : ['name' => 'Ana Maria', $field => str_repeat('a', $length)];

    PatientData::fromInput($input($max), $this->today);

    expect(($this->violations)($input($max + 1)))->toBe([[$field, 'TEXT_TOO_LONG']]);
})->with([
    'referral' => ['referral', 200],
    'profession' => ['profession', 80],
    'rg' => ['rg', 20],
    'street' => ['address.street', 200],
    'district' => ['address.district', 50],
    'number' => ['address.number', 10],
]);

test('RN-PAC-010: the e-mail has at most 150 characters', function (): void {
    // The local part stops at 64 characters: the length goes into labels of the domain.
    $email = static function (int $length): string {
        $room = $length - strlen('ana@.com');
        $letters = $room - intdiv($room, 61);
        $domain = implode('.', str_split(str_repeat('a', $letters), 60));

        return "ana@{$domain}.com";
    };

    expect(PatientData::fromInput(['name' => 'Ana Maria', 'email' => $email(150)], $this->today)->email?->value)->toHaveLength(150)
        ->and(($this->violations)(['name' => 'Ana Maria', 'email' => $email(151)]))->toBe([['email', 'EMAIL_TOO_LONG']])
        ->and(($this->violations)(['name' => 'Ana Maria', 'email' => 'ana@']))->toBe([['email', 'EMAIL_INVALID']]);
});

test('RN-PAC-011: a minor keeps the guardian; without the guardian\'s name the record warns', function (): void {
    $guardian = ['name' => 'Carla Mendes', 'cpf' => '390.533.447-05', 'relationship' => 'Mãe'];
    $minor = PatientData::fromInput(['name' => 'Pedro Mendes', 'birth_date' => '2015-05-10', 'guardian' => $guardian], $this->today);
    $alone = PatientData::fromInput(['name' => 'Pedro Mendes', 'birth_date' => '2015-05-10'], $this->today);

    expect($minor->guardian?->name?->value)->toBe('Carla Mendes')
        ->and($minor->guardian?->cpf?->value)->toBe('39053344705')
        ->and($minor->guardian?->relationship?->value)->toBe('Mãe')
        ->and($minor->guardianMissingOn($this->today))->toBeFalse()
        ->and($alone->guardian)->toBeNull()
        ->and($alone->guardianMissingOn($this->today))->toBeTrue();
});

test('RN-PAC-011: the guardian is dropped for an adult or without a birth date (T-138)', function (?string $birth): void {
    $data = PatientData::fromInput(['name' => 'Pedro Mendes', 'birth_date' => $birth, 'guardian' => ['name' => 'Carla Mendes']], $this->today);

    expect($data->guardian)->toBeNull()
        ->and($data->guardianMissingOn($this->today))->toBeFalse();
})->with([
    'turned 18 today' => ['2008-12-18'],
    'no birth date' => [null],
]);

test('RN-PAC-011: the guardian is optional but validated when given', function (): void {
    expect(($this->violations)(['name' => 'Pedro Mendes', 'birth_date' => '2015-05-10', 'guardian' => ['cpf' => '123', 'name' => '4ndré']]))
        ->toBe([['guardian.name', 'PERSON_NAME_INVALID'], ['guardian.cpf', 'CPF_INVALID']]);
});

test('RN-PAC-009: the reference dentist is an identifier', function (): void {
    expect(($this->violations)(['name' => 'Ana Maria', 'reference_dentist_id' => 'rui']))->toBe([['reference_dentist_id', 'REFERENCE_DENTIST_INVALID']]);
});

test('RN-GER-008: every broken field comes back at once, the address ones under "address"', function (): void {
    expect(($this->violations)([
        'name' => 'Ana',
        'cpf' => '123',
        'birth_date' => '2030-01-01',
        'mobile' => 'x',
        'address' => ['cep' => '1', 'state' => 'XX'],
    ]))->toBe([
        ['name', 'NAME_TOO_SHORT'],
        ['cpf', 'CPF_INVALID'],
        ['birth_date', 'BIRTH_DATE_IN_FUTURE'],
        ['mobile', 'PHONE_INVALID'],
        ['address.cep', 'CEP_INVALID'],
        ['address.state', 'STATE_INVALID'],
    ]);
});

test('RN-PAC-021: the masked CPF shows only the middle digits', function (): void {
    expect((new Cpf('529.982.247-25'))->masked())->toBe('***.982.247-**');
});
