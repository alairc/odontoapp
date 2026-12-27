<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\ClinicalNote;
use OdontoApp\ClinicalRecords\Domain\NoteVersion;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ClinicalText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/*
 * The evolution and its addendum (RN-PRO-001 to 007, ADR-0010). Recorded on
 * 2026-12-20 at 09:00 in São Paulo by Dra. Maria Teles.
 */

mutates(ClinicalNote::class, NoteVersion::class, ClinicalText::class, AttendanceDate::class, ChangeReason::class);

beforeEach(function (): void {
    $this->at = new DateTimeImmutable('2026-12-20 09:00:00', new DateTimeZone('America/Sao_Paulo'));
    $this->maria = new Uuid('0193b4c2-0000-7000-8000-000000000001');
    $this->rafael = new Uuid('0193b4c2-0000-7000-8000-000000000002');
    $this->note = ClinicalNote::record(
        new Uuid('0193b4c2-0000-7000-8000-0000000000a1'),
        new Uuid('0193b4c2-0000-7000-8000-0000000000c1'),
        new Uuid('0193b4c2-0000-7000-8000-0000000000b1'),
        $this->maria,
        new AttendanceDate('2026-12-19', '2026-12-20'),
        new ClinicalText('Restauração em resina no dente 26.'),
        $this->at,
    );
    $this->fails = static function (callable $action, string $code, ErrorKind $kind = ErrorKind::BusinessRule): void {
        try {
            $action();
        } catch (DomainException $error) {
            expect([$error->errorCode, $error->kind])->toBe([$code, $kind]);

            return;
        }

        throw new RuntimeException("Expected {$code}.");
    };
});

test('RN-PRO-001: the day of the visit is a real day, never after today', function (): void {
    expect((new AttendanceDate('2026-12-20', '2026-12-20'))->value)->toBe('2026-12-20')
        ->and(AttendanceDate::stored('2020-02-29')->value)->toBe('2020-02-29');

    ($this->fails)(fn () => new AttendanceDate('2026-12-21', '2026-12-20'), 'CLINICAL_NOTE_DATE_IN_FUTURE');
    ($this->fails)(fn () => new AttendanceDate('2026-02-30', '2026-12-20'), 'DATE_INVALID');
    ($this->fails)(fn () => new AttendanceDate('20/12/2026', '2026-12-20'), 'DATE_INVALID');
    ($this->fails)(fn () => new AttendanceDate('', '2026-12-20'), 'DATE_INVALID');
});

test('RN-PRO-002: the text is required, keeps its lines and has at most 5,000 characters', function (): void {
    expect((new ClinicalText("  Anestesia.\r\nExodontia do 38.\rSutura.  "))->value)->toBe("Anestesia.\nExodontia do 38.\nSutura.")
        ->and((new ClinicalText(str_repeat('á', 5000)))->value)->toHaveLength(5000);

    ($this->fails)(fn () => new ClinicalText(" \n "), 'CLINICAL_TEXT_REQUIRED');
    ($this->fails)(fn () => new ClinicalText(str_repeat('a', 5001)), 'CLINICAL_TEXT_TOO_LONG');
});

test('RN-PRO-004: the reason of a change is required and has at most 500 characters', function (): void {
    expect((new ChangeReason("  Erro   de\ndigitação "))->value)->toBe('Erro de digitação')
        ->and((new ChangeReason(str_repeat('é', 500)))->value)->toHaveLength(500);

    ($this->fails)(fn () => new ChangeReason('   '), 'REASON_REQUIRED');
    ($this->fails)(fn () => new ChangeReason(str_repeat('a', 501)), 'REASON_TOO_LONG');
});

test('RN-PRO-004: the author corrects within 24 hours; what was replaced stays as a version with the reason', function (): void {
    $later = $this->at->modify('+23 hours 59 minutes 59 seconds');
    $this->note->correct($this->maria, new ClinicalText('Restauração em resina no dente 27.'), new AttendanceDate('2026-12-20', '2026-12-20'), new ChangeReason('Dente errado'), $later);

    expect($this->note->text()->value)->toBe('Restauração em resina no dente 27.')
        ->and($this->note->attendedOn()?->value)->toBe('2026-12-20')
        ->and($this->note->versions())->toHaveCount(1)
        ->and($this->note->newVersions())->toHaveCount(1);

    $version = $this->note->versions()[0];
    expect([$version->number, $version->text->value, $version->attendedOn?->value, $version->replacedBy, $version->replacedAt, $version->reason->value])
        ->toEqual([1, 'Restauração em resina no dente 26.', '2026-12-19', $this->maria, $later, 'Dente errado']);

    $this->note->markVersionsStored();
    $this->note->correct($this->maria, new ClinicalText('Texto final.'), null, new ChangeReason('Complemento'), $later);

    expect($this->note->attendedOn()?->value)->toBe('2026-12-20')
        ->and(array_map(static fn (NoteVersion $v): int => $v->number, $this->note->versions()))->toBe([1, 2])
        ->and($this->note->newVersions())->toHaveCount(1)
        ->and($this->note->newVersions()[0]->text->value)->toBe('Restauração em resina no dente 27.');
});

test('RN-PRO-004: someone else never corrects, and nobody corrects after 24 hours (CA-PRO-006)', function (): void {
    $text = new ClinicalText('Outro texto.');
    $reason = new ChangeReason('Motivo');

    ($this->fails)(fn () => $this->note->correct($this->rafael, $text, null, $reason, $this->at), 'CLINICAL_NOTE_EDIT_NOT_ALLOWED', ErrorKind::NotAllowed);
    ($this->fails)(fn () => $this->note->correct($this->maria, $text, null, $reason, $this->at->modify('+24 hours')), 'CLINICAL_NOTE_LOCKED');

    expect($this->note->isEditableAt($this->at->modify('+24 hours -1 second')))->toBeTrue()
        ->and($this->note->isEditableAt($this->at->modify('+24 hours')))->toBeFalse()
        ->and($this->note->versions())->toBe([]);
});

test('RN-PRO-005: the author or the titular annuls with a reason, at any time; it stays, annulled', function (): void {
    $much = $this->at->modify('+40 days');
    $this->note->annul($this->rafael, true, new ChangeReason('Paciente errado'), $much);

    expect($this->note->isAnnulled())->toBeTrue()
        ->and($this->note->annulledBy())->toEqual($this->rafael)
        ->and($this->note->annulledAt())->toEqual($much)
        ->and($this->note->annulReason()?->value)->toBe('Paciente errado')
        ->and($this->note->text()->value)->toBe('Restauração em resina no dente 26.');

    ($this->fails)(fn () => $this->note->annul($this->maria, false, new ChangeReason('De novo'), $much), 'CLINICAL_NOTE_ANNULLED');
    ($this->fails)(fn () => $this->note->correct($this->maria, new ClinicalText('x'), null, new ChangeReason('y'), $this->at), 'CLINICAL_NOTE_ANNULLED');
});

test('RN-PRO-005: someone who is neither the author nor the titular does not annul', function (): void {
    ($this->fails)(fn () => $this->note->annul($this->rafael, false, new ChangeReason('Motivo'), $this->at), 'CLINICAL_NOTE_ANNUL_NOT_ALLOWED', ErrorKind::NotAllowed);
    expect($this->note->isAnnulled())->toBeFalse();

    $this->note->annul($this->maria, false, new ChangeReason('Duplicada'), $this->at);
    expect($this->note->annulledBy())->toEqual($this->maria);
});

test('RN-PRO-007: an addendum hangs under the evolution, with its own author and date, by anyone, after 24 hours too', function (): void {
    $later = $this->at->modify('+3 days');
    $addendum = $this->note->addendum(new Uuid('0193b4c2-0000-7000-8000-0000000000a2'), $this->rafael, new ClinicalText('Paciente sem dor.'), $later);

    expect($addendum->addendumOf())->toEqual($this->note->id())
        ->and($addendum->authorId())->toEqual($this->rafael)
        ->and($addendum->recordedAt())->toEqual($later)
        ->and($addendum->attendedOn())->toBeNull()
        ->and($addendum->patientId())->toEqual($this->note->patientId())
        ->and($addendum->clinicId())->toEqual($this->note->clinicId())
        ->and($addendum->version())->toBe(0);

    $addendum->correct($this->rafael, new ClinicalText('Paciente sem dor, bem.'), new AttendanceDate('2026-12-20', '2026-12-20'), new ChangeReason('Complemento'), $later);
    expect($addendum->attendedOn())->toBeNull()
        ->and($addendum->versions()[0]->attendedOn)->toBeNull();

    ($this->fails)(fn () => $addendum->addendum(new Uuid('0193b4c2-0000-7000-8000-0000000000a3'), $this->maria, new ClinicalText('x'), $later), 'CLINICAL_NOTE_IS_ADDENDUM');
    ($this->fails)(fn () => $addendum->correct($this->rafael, new ClinicalText('y'), null, new ChangeReason('z'), $later->modify('+24 hours')), 'CLINICAL_NOTE_LOCKED');
});

test('RN-PRO-007: an annulled evolution takes no addendum', function (): void {
    $this->note->annul($this->maria, false, new ChangeReason('Paciente errado'), $this->at);

    ($this->fails)(fn () => $this->note->addendum(new Uuid('0193b4c2-0000-7000-8000-0000000000a2'), $this->rafael, new ClinicalText('x'), $this->at), 'CLINICAL_NOTE_ANNULLED');
});

test('RN-PRO-004: a stored note counts its stored versions as stored', function (): void {
    $version = new NoteVersion(1, new ClinicalText('Antes'), AttendanceDate::stored('2026-12-19'), $this->maria, $this->at, new ChangeReason('Motivo'));
    $note = ClinicalNote::restore($this->note->id(), $this->note->clinicId(), $this->note->patientId(), null, $this->maria, AttendanceDate::stored('2026-12-19'), new ClinicalText('Depois'), $this->at, [$version], null, null, null, null, 3);

    expect($note->versions())->toBe([$version])
        ->and($note->newVersions())->toBe([])
        ->and($note->version())->toBe(3)
        ->and($note->isAnnulled())->toBeFalse();
});
