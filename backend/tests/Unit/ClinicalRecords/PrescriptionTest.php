<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\Documents\IssuedData;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\Prescription;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionItem;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

mutates(Prescription::class, PrescriptionItem::class, PrescriptionText::class);

function rxUuid(int $n): Uuid
{
    return new Uuid(sprintf('01940000-0000-7000-8000-%012d', $n));
}

function rxAt(string $time = '09:00'): DateTimeImmutable
{
    return new DateTimeImmutable("2026-12-24 {$time}:00", new DateTimeZone('America/Sao_Paulo'));
}

function rxItem(string $medication = 'Dipirona 500 mg', PrescriptionUse $use = PrescriptionUse::Internal): PrescriptionItem
{
    return new PrescriptionItem(PrescriptionText::medication($medication), null, null, null, $use);
}

/** A draft by Maria (1), the Professional, for the patient (2). */
function rxDraft(?array $items = null): Prescription
{
    return Prescription::draft(rxUuid(9), rxUuid(100), rxUuid(2), rxUuid(1), $items ?? [rxItem()], null, rxUuid(1), rxAt());
}

function rxIssued(string $date = '2026-12-24'): IssuedData
{
    return new IssuedData('Mariana Lopes', 'Maria Teles', '12345', 'SP', 'Clínica Sorriso Vivo', 'Rua das Flores, 100 - Centro - São Paulo/SP - CEP 01310-100', 'São Paulo', 'SP', null, $date);
}

function rxError(callable $call): string
{
    try {
        $call();
    } catch (DomainException $e) {
        $field = $e->violations === [] ? '' : '@'.$e->violations[0]->field;

        return $e->errorCode.'/'.$e->kind->name.$field;
    }

    return 'none';
}

test('RN-PRO-042: a prescription has 1 to 30 items; an empty or longer one is refused on the items field', function (): void {
    expect(rxError(fn () => rxDraft([])))->toBe('PRESCRIPTION_ITEMS_REQUIRED/BusinessRule@items')
        ->and(rxError(fn () => rxDraft(array_fill(0, 31, rxItem()))))->toBe('PRESCRIPTION_ITEMS_LIMIT/BusinessRule@items')
        ->and(rxDraft(array_fill(0, 30, rxItem()))->items())->toHaveCount(30)
        ->and(rxDraft([rxItem()])->items())->toHaveCount(1);

    $draft = rxDraft();
    expect(rxError(fn () => $draft->change(1, rxUuid(1), [], null, rxUuid(1), rxAt('09:05'))))->toBe('VERSION_CONFLICT/Conflict');
    $draft->markPersisted();
    expect(rxError(fn () => $draft->change(1, rxUuid(1), array_fill(0, 31, rxItem()), null, rxUuid(1), rxAt('09:05'))))->toBe('PRESCRIPTION_ITEMS_LIMIT/BusinessRule@items')
        ->and($draft->items())->toHaveCount(1);
});

test('RN-PRO-042: internal and external items come apart, each in the order typed (CA-PRO-004)', function (): void {
    $draft = rxDraft([
        rxItem('Ibuprofeno 600 mg'),
        rxItem('Clorexidina 0,12%', PrescriptionUse::External),
        rxItem('Dipirona 500 mg'),
    ]);

    $names = static fn (array $items): array => array_map(static fn (PrescriptionItem $item): string => $item->medication->value, $items);

    expect($names($draft->itemsOf(PrescriptionUse::Internal)))->toBe(['Ibuprofeno 600 mg', 'Dipirona 500 mg'])
        ->and($names($draft->itemsOf(PrescriptionUse::External)))->toBe(['Clorexidina 0,12%'])
        ->and($names($draft->items()))->toBe(['Ibuprofeno 600 mg', 'Clorexidina 0,12%', 'Dipirona 500 mg']);
});

test('RN-PRO-042: an item copied from a template takes its name as the medicine and its description on a line below the posology', function (): void {
    $template = PrescriptionTemplate::create(rxUuid(50), rxUuid(100), PrescriptionText::name('Amoxicilina'), PrescriptionUse::Internal, PrescriptionText::optionalLine('500 mg'), PrescriptionText::optionalLine('Cápsula'), PrescriptionText::optionalText('1 cápsula de 8 em 8 horas.'), PrescriptionText::optionalText('Não interromper antes do fim.'));
    $bare = PrescriptionTemplate::create(rxUuid(51), rxUuid(100), PrescriptionText::name('Bochecho'), PrescriptionUse::External, null, null, null, PrescriptionText::optionalText('Não engolir.'));
    $empty = PrescriptionTemplate::create(rxUuid(52), rxUuid(100), PrescriptionText::name('Atestado'), PrescriptionUse::Internal, null, null, null, null);

    expect(PrescriptionItem::fromTemplate($template)->toArray())->toBe([
        'medication' => 'Amoxicilina',
        'concentration' => '500 mg',
        'presentation' => 'Cápsula',
        'posology' => "1 cápsula de 8 em 8 horas.\nNão interromper antes do fim.",
        'use' => 'internal',
    ])
        ->and(PrescriptionItem::fromTemplate($bare)->toArray())->toBe(['medication' => 'Bochecho', 'concentration' => null, 'presentation' => null, 'posology' => 'Não engolir.', 'use' => 'external'])
        ->and(PrescriptionItem::fromTemplate($empty)->posology)->toBeNull();
});

test('RN-PRO-042: the medicine is required and fits 150 characters, short names written by hand included; the guidance fits 2,000 with its lines', function (): void {
    expect(PrescriptionText::medication('  AAS   100 mg ')->value)->toBe('AAS 100 mg')
        ->and(PrescriptionText::medication('A')->value)->toBe('A')
        ->and(PrescriptionText::medication(str_repeat('m', 150))->value)->toHaveLength(150)
        ->and(rxError(fn () => PrescriptionText::medication(" \n ")))->toBe('PRESCRIPTION_TEXT_REQUIRED/BusinessRule')
        ->and(rxError(fn () => PrescriptionText::medication(str_repeat('m', 151))))->toBe('PRESCRIPTION_TEXT_TOO_LONG/BusinessRule')
        ->and(PrescriptionText::guidance("  Evitar alimentos quentes.\r\nRetornar em 7 dias.  ")?->value)->toBe("Evitar alimentos quentes.\nRetornar em 7 dias.")
        ->and(PrescriptionText::guidance(str_repeat('g', 2000))?->value)->toHaveLength(2000)
        ->and(PrescriptionText::guidance(" \n "))->toBeNull()
        ->and(PrescriptionText::guidance(null))->toBeNull()
        ->and(rxError(fn () => PrescriptionText::guidance(str_repeat('g', 2001))))->toBe('PRESCRIPTION_TEXT_TOO_LONG/BusinessRule');

    try {
        PrescriptionText::guidance(str_repeat('g', 2001));
    } catch (DomainException $e) {
        expect($e->getMessage())->toBe('O texto pode ter no máximo 2.000 caracteres.');
    }
});

test('RN-PRO-046: a draft changes freely; once issued it changes no more and is not removed', function (): void {
    $draft = rxDraft();
    $draft->markPersisted();
    $guidance = PrescriptionText::guidance('Retornar em 7 dias.');

    $draft->change(1, rxUuid(3), [rxItem('Ibuprofeno 600 mg'), rxItem('Clorexidina', PrescriptionUse::External)], $guidance, rxUuid(4), rxAt('09:05'));

    expect($draft->professionalId()->equals(rxUuid(3)))->toBeTrue()
        ->and($draft->items())->toHaveCount(2)
        ->and($draft->guidance())->toBe($guidance)
        ->and($draft->updatedBy()->equals(rxUuid(4)))->toBeTrue()
        ->and($draft->updatedAt())->toEqual(rxAt('09:05'))
        ->and($draft->createdBy()->equals(rxUuid(1)))->toBeTrue()
        ->and($draft->createdAt())->toEqual(rxAt());

    $draft->markPersisted();
    $draft->issue(2, rxUuid(3), rxIssued(), rxAt('09:10'));

    expect($draft->isIssued())->toBeTrue()
        ->and($draft->isDraft())->toBeFalse()
        ->and($draft->issued()?->patientName)->toBe('Mariana Lopes')
        ->and($draft->issuedAt())->toEqual(rxAt('09:10'))
        ->and($draft->updatedBy()->equals(rxUuid(3)))->toBeTrue()
        ->and($draft->updatedAt())->toEqual(rxAt('09:10'));

    $draft->markPersisted();
    expect(rxError(fn () => $draft->change(3, rxUuid(3), [rxItem()], null, rxUuid(3), rxAt('09:15'))))->toBe('PRESCRIPTION_NOT_DRAFT/BusinessRule')
        ->and(rxError(fn () => $draft->remove(3, rxUuid(3), rxAt('09:15'))))->toBe('PRESCRIPTION_NOT_DRAFT/BusinessRule')
        ->and(rxError(fn () => $draft->issue(3, rxUuid(3), rxIssued(), rxAt('09:15'))))->toBe('PRESCRIPTION_NOT_DRAFT/BusinessRule');
});

test('RN-PRO-046: only the Professional of the prescription issues it, at the version seen', function (): void {
    $draft = rxDraft();
    $draft->markPersisted();

    expect(rxError(fn () => $draft->issue(1, rxUuid(4), rxIssued(), rxAt())))->toBe('PRESCRIPTION_ISSUE_NOT_ALLOWED/NotAllowed')
        ->and(rxError(fn () => $draft->issue(2, rxUuid(1), rxIssued(), rxAt())))->toBe('VERSION_CONFLICT/Conflict')
        ->and($draft->isDraft())->toBeTrue();
});

test('RN-PRO-046: a draft is removed without a reason; it keeps who removed it and when', function (): void {
    $draft = rxDraft();
    $draft->markPersisted();

    expect(rxError(fn () => $draft->remove(2, rxUuid(4), rxAt('09:05'))))->toBe('VERSION_CONFLICT/Conflict');

    $draft->remove(1, rxUuid(4), rxAt('09:05'));

    expect($draft->isRemoved())->toBeTrue()
        ->and($draft->removedBy()?->equals(rxUuid(4)))->toBeTrue()
        ->and($draft->removedAt())->toEqual(rxAt('09:05'));
});

test('RN-PRO-046: the Professional or the titular annuls an issued prescription with a reason, once', function (): void {
    $draft = rxDraft();
    $draft->markPersisted();
    $reason = new ChangeReason('Dose errada.');

    expect(rxError(fn () => $draft->annul(1, rxUuid(1), false, $reason, rxAt())))->toBe('PRESCRIPTION_NOT_ISSUED/BusinessRule');

    $draft->issue(1, rxUuid(1), rxIssued(), rxAt('09:05'));
    $draft->markPersisted();

    expect(rxError(fn () => $draft->annul(2, rxUuid(4), false, $reason, rxAt())))->toBe('PRESCRIPTION_ANNUL_NOT_ALLOWED/NotAllowed')
        ->and(rxError(fn () => $draft->annul(1, rxUuid(1), false, $reason, rxAt())))->toBe('VERSION_CONFLICT/Conflict');

    $draft->annul(2, rxUuid(4), true, $reason, rxAt('09:10'));

    expect($draft->isAnnulled())->toBeTrue()
        ->and($draft->annulledBy()?->equals(rxUuid(4)))->toBeTrue()
        ->and($draft->annulledAt())->toEqual(rxAt('09:10'))
        ->and($draft->annulReason())->toBe($reason);

    $draft->markPersisted();
    expect(rxError(fn () => $draft->annul(3, rxUuid(1), false, $reason, rxAt())))->toBe('PRESCRIPTION_ANNULLED/BusinessRule');

    $own = rxDraft();
    $own->markPersisted();
    $own->issue(1, rxUuid(1), rxIssued(), rxAt());
    $own->markPersisted();
    $own->annul(2, rxUuid(1), false, $reason, rxAt('09:20'));
    expect($own->isAnnulled())->toBeTrue();
});
