<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Domain\AgendaColor;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\IdentityAccess\Domain\ValueObject\Cro;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use Tests\Support\IdentityAccess\Violated;

mutates(MemberProfile::class, Cro::class);

test('RN-IAM-013: a professional has a name, the kind and an agenda colour; the CRO is optional', function (): void {
    $profile = MemberProfile::fromInput('  Maria   Teles ', 'professional', 'dark_green');

    expect($profile->name->value)->toBe('Maria Teles')
        ->and($profile->kind)->toBe(UserKind::Professional)
        ->and($profile->agendaColor)->toBe(AgendaColor::DarkGreen)
        ->and($profile->cro)->toBeNull();
});

test('RN-IAM-016: the CRO keeps only digits and the state in upper case', function (): void {
    $profile = MemberProfile::fromInput('Maria Teles', 'professional', 'blue', ' 12.345 ', ' sp ');

    expect($profile->cro?->number)->toBe('12345')
        ->and($profile->cro?->state->value)->toBe('SP');
});

test('RN-IAM-013: a collaborator has neither agenda colour nor CRO', function (): void {
    $profile = MemberProfile::fromInput('Joana Lima', 'collaborator', '  ', null, '');

    expect($profile->kind)->toBe(UserKind::Collaborator)
        ->and($profile->agendaColor)->toBeNull()
        ->and($profile->cro)->toBeNull();
});

test('RN-IAM-013: the kind is only Professional or Collaborator; the legacy Admin does not exist', function (string $kind): void {
    expect(Violated::fields(fn () => MemberProfile::fromInput('Maria Teles', $kind, 'blue')))
        ->toBe([['USER_KIND_INVALID', 'kind']]);
})->with(['admin', '9', '', 'Professional']);

test('RN-IAM-016: the six legacy colours are the only agenda colours', function (): void {
    expect(array_map(static fn (AgendaColor $color): string => $color->value, AgendaColor::cases()))
        ->toBe(['dark_green', 'gray', 'green', 'blue', 'yellow', 'red'])
        ->and(Violated::fields(fn () => MemberProfile::fromInput('Maria Teles', 'professional', 'pink')))
        ->toBe([['AGENDA_COLOR_INVALID', 'agenda_color']]);
});

test('RN-IAM-016: a professional needs an agenda colour', function (): void {
    expect(Violated::fields(fn () => MemberProfile::fromInput('Maria Teles', 'professional', ' ')))
        ->toBe([['AGENDA_COLOR_REQUIRED', 'agenda_color']]);
});

test('RN-IAM-013: a collaborator with an agenda colour or a CRO is refused, field by field', function (): void {
    expect(Violated::fields(fn () => MemberProfile::fromInput('Joana Lima', 'collaborator', 'red', '123', 'SP')))
        ->toBe([['PROFESSIONAL_ONLY', 'agenda_color'], ['PROFESSIONAL_ONLY', 'cro_number']])
        ->and(Violated::fields(fn () => MemberProfile::fromInput('Joana Lima', 'collaborator', null, null, 'SP')))
        ->toBe([['CRO_INCOMPLETE', 'cro_number'], ['PROFESSIONAL_ONLY', 'cro_number']]);
});

test('RN-IAM-016: the CRO needs both number and state, a number of up to 8 digits and a real state', function (): void {
    expect(Violated::fields(fn () => Cro::fromInput('12345', null)))->toBe([['CRO_INCOMPLETE', 'cro_state']])
        ->and(Violated::fields(fn () => Cro::fromInput(null, 'SP')))->toBe([['CRO_INCOMPLETE', 'cro_number']])
        ->and(Violated::fields(fn () => Cro::fromInput('123456789', 'SP')))->toBe([['CRO_INVALID', 'cro_number']])
        ->and(Violated::fields(fn () => Cro::fromInput('12A45', 'XX')))->toBe([['CRO_INVALID', 'cro_number'], ['STATE_INVALID', 'cro_state']])
        ->and(Cro::fromInput('12345678', 'rj')?->number)->toBe('12345678')
        ->and(Cro::fromInput('1/2-3 4', 'AM')?->number)->toBe('1234')
        ->and(Cro::fromInput(null, null))->toBeNull()
        ->and(Cro::fromInput(' ', ' '))->toBeNull();
});

test('RN-GER-008: every broken field of a profile is reported at once', function (): void {
    expect(Violated::fields(fn () => MemberProfile::fromInput('', 'admin', 'pink', '12345', 'XX')))->toBe([
        ['PERSON_NAME_REQUIRED', 'name'],
        ['USER_KIND_INVALID', 'kind'],
        ['AGENDA_COLOR_INVALID', 'agenda_color'],
        ['STATE_INVALID', 'cro_state'],
    ]);
});
