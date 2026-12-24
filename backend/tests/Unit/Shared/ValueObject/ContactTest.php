<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Phone;

mutates(Phone::class, Email::class, PersonName::class);

// Phone ----------------------------------------------------------------------

test('RN-PAC-004: a phone is kept as area code + number, only digits', function (string $input, string $digits, string $formatted, bool $mobile): void {
    $phone = new Phone($input);

    expect($phone->value)->toBe($digits)
        ->and((string) $phone)->toBe($digits)
        ->and($phone->formatted())->toBe($formatted)
        ->and($phone->isMobile())->toBe($mobile)
        ->and($phone->areaCode())->toBe(substr($digits, 0, 2));
})->with([
    'mobile, masked' => ['(11) 98765-4321', '11987654321', '(11) 98765-4321', true],
    'mobile, digits' => ['92991234567', '92991234567', '(92) 99123-4567', true],
    'mobile, +55' => ['+55 (21) 99876-5432', '21998765432', '(21) 99876-5432', true],
    'mobile, +55 no spaces' => ['+5511987654321', '11987654321', '(11) 98765-4321', true],
    'landline starting with 2' => ['(21) 2345-6789', '2123456789', '(21) 2345-6789', false],
    'landline starting with 3' => ['11 3456.7890', '1134567890', '(11) 3456-7890', false],
    'landline starting with 5' => ['(99) 5123-4567', '9951234567', '(99) 5123-4567', false],
    'mobile, last area code' => ['(99) 91234-5678', '99912345678', '(99) 91234-5678', true],
    'spaces before +55' => ['  +55 11 98765-4321', '11987654321', '(11) 98765-4321', true],
]);

/** The 67 area codes of the Anatel numbering plan. */
const ANATEL_AREA_CODES = [
    11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38,
    41, 42, 43, 44, 45, 46, 47, 48, 49, 51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69,
    71, 73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89, 91, 92, 93, 94, 95, 96, 97, 98, 99,
];

test('RN-PAC-004: exactly the area codes of the Anatel plan are accepted', function (): void {
    $accepted = [];

    foreach (range(0, 99) as $code) {
        $ddd = sprintf('%02d', $code);

        try {
            new Phone("({$ddd}) 98765-4321");
            new Phone("({$ddd}) 3456-7890");
            $accepted[] = $code;
        } catch (DomainException) {
            // refused: not in the plan
        }
    }

    expect(ANATEL_AREA_CODES)->toHaveCount(67)
        ->and($accepted)->toBe(ANATEL_AREA_CODES);
});

test('RN-PAC-004: an invalid phone is refused with PHONE_INVALID', function (string $input): void {
    try {
        new Phone($input);
        $this->fail('Expected PHONE_INVALID.');
    } catch (DomainException $error) {
        expect($error->errorCode)->toBe('PHONE_INVALID');
    }
})->with([
    'no area code' => '98765-4321',
    'mobile without the leading 9' => '(11) 88765-4321',
    'landline starting with 6' => '(11) 6345-6789',
    'landline starting with 1' => '(11) 1345-6789',
    'area code that does not exist' => '(20) 98765-4321',
    'area code with zero' => '(01) 98765-4321',
    'area code 10' => '(10) 98765-4321',
    'too long' => '(11) 98765-43210',
    'too short' => '(11) 9876-543',
    'other country code' => '+1 (11) 98765-4321',
    '55 without plus is not a country code' => '5511987654321',
    'plus in the middle' => '11+987654321',
    'letters' => '(11) 9876A-4321',
    'empty' => '',
]);

test('RN-PAC-004: two phones with and without mask are equal', function (): void {
    expect((new Phone('(11) 98765-4321'))->equals(new Phone('+55 11 987654321')))->toBeTrue()
        ->and((new Phone('(11) 98765-4321'))->equals(new Phone('(11) 98765-4320')))->toBeFalse();
});

// Email ----------------------------------------------------------------------

test('RN-IAM-011: an e-mail is trimmed and kept in lower case', function (string $input, string $value): void {
    $email = new Email($input);

    expect($email->value)->toBe($value)
        ->and((string) $email)->toBe($value);
})->with([
    'plain' => ['ana@clinica.example', 'ana@clinica.example'],
    'upper case and spaces' => ['  Ana.Souza@Clinica.Example.COM ', 'ana.souza@clinica.example.com'],
    'plus tag' => ['ana+agenda@clinica.example', 'ana+agenda@clinica.example'],
]);

test('RN-IAM-011: an invalid e-mail is refused with EMAIL_INVALID', function (string $input): void {
    expect(fn () => new Email($input))->toThrow(DomainException::class, 'E-mail inválido.');
})->with([
    'no at' => 'ana.clinica.example',
    'no domain dot' => 'ana@localhost',
    'dot only before the at' => 'ana.souza@localhost',
    'domain ending in a dot' => 'ana@clinica.',
    'two ats' => 'ana@@clinica.example',
    'space inside' => 'ana souza@clinica.example',
    'empty' => '',
    'longer than 254' => str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61).'.com',
]);

test('RN-IAM-011: an e-mail of exactly 254 characters is accepted', function (): void {
    $address = str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 57).'.com';

    expect(strlen($address))->toBe(254)
        ->and((new Email($address))->value)->toBe($address);
});

test('RN-IAM-011: two spellings of the same e-mail are equal', function (): void {
    expect((new Email('ANA@clinica.example'))->equals(new Email('ana@CLINICA.example')))->toBeTrue()
        ->and((new Email('ana@clinica.example'))->equals(new Email('bia@clinica.example')))->toBeFalse();
});

// PersonName -----------------------------------------------------------------

test('ADR-0001: a person name keeps accents and loses extra spaces', function (string $input, string $value, string $first): void {
    $name = new PersonName($input);

    expect($name->value)->toBe($value)
        ->and((string) $name)->toBe($value)
        ->and($name->firstName())->toBe($first);
})->with([
    'simple' => ['Maria da Silva', 'Maria da Silva', 'Maria'],
    'spaces' => ["  João \t da   Silva-Neto \n", 'João da Silva-Neto', 'João'],
    'apostrophe' => ["Maria D'Ávila", "Maria D'Ávila", 'Maria'],
    'typographic apostrophe and dot' => ['Ana M. D’Ávila', 'Ana M. D’Ávila', 'Ana'],
    'single word' => ['Ana', 'Ana', 'Ana'],
    'one letter' => ['A', 'A', 'A'],
]);

test('ADR-0001: a decomposed accent (NFD) is normalized, so both spellings are equal', function (): void {
    $decomposed = new PersonName("Jos\u{0065}\u{0301}");
    $composed = new PersonName("Jos\u{00E9}");

    expect($decomposed->value)->toBe("Jos\u{00E9}")
        ->and($decomposed->equals($composed))->toBeTrue()
        ->and($decomposed->equals(new PersonName('Jose')))->toBeFalse();
});

test('ADR-0001: an invalid person name is refused with its own code', function (string $input, string $code): void {
    try {
        new PersonName($input);
        $this->fail("Expected {$code}.");
    } catch (DomainException $error) {
        expect($error->errorCode)->toBe($code);
    }
})->with([
    'empty' => ['', 'PERSON_NAME_REQUIRED'],
    'blank' => [" \t\n ", 'PERSON_NAME_REQUIRED'],
    'digits' => ['Maria 2', 'PERSON_NAME_INVALID'],
    'symbol' => ['Maria @ Silva', 'PERSON_NAME_INVALID'],
    'starts with a hyphen' => ['-Maria', 'PERSON_NAME_INVALID'],
    'starts with a dot' => ['.Maria', 'PERSON_NAME_INVALID'],
    'control character' => ["Maria\x00Silva", 'PERSON_NAME_INVALID'],
    'not valid UTF-8' => ["Maria \xFF Silva", 'PERSON_NAME_INVALID'],
    'longer than 150' => [str_repeat('a', 151), 'PERSON_NAME_TOO_LONG'],
]);

test('RN-GER-008: a name too long says the limit to the user', function (): void {
    expect(fn () => new PersonName(str_repeat('a', 151)))->toThrow(DomainException::class, 'O nome pode ter no máximo 150 caracteres.');
});

test('ADR-0001: a name of exactly 150 characters is accepted, counted in characters, not bytes', function (): void {
    $name = str_repeat('é', 150);

    expect(mb_strlen((new PersonName($name))->value))->toBe(PersonName::MAX_LENGTH)
        ->and(PersonName::MAX_LENGTH)->toBe(150);
});
