<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\Certificates\Certificate;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificatePurpose;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateTerms;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateText;
use OdontoApp\ClinicalRecords\Domain\Certificates\CidConsent;
use OdontoApp\ClinicalRecords\Domain\Certificates\IssuedData;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

mutates(Certificate::class, CertificateTerms::class, CertificateText::class, CertificatePurpose::class, IssuedData::class, CidConsent::class);

const CERT_TODAY = '2026-12-24';

function certUuid(int $n): Uuid
{
    return new Uuid(sprintf('01940000-0000-7000-8000-%012d', $n));
}

function certAt(string $time = '09:00'): DateTimeImmutable
{
    return new DateTimeImmutable("2026-12-24 {$time}:00", new DateTimeZone('America/Sao_Paulo'));
}

/**
 * @param  array<string, mixed>  $input
 */
function terms(array $input = []): CertificateTerms
{
    $input = ['date' => CERT_TODAY, 'start' => null, 'end' => null, 'days' => null, 'purpose' => null, 'other' => null, 'cid' => null, ...$input];

    return CertificateTerms::fromInput($input['date'], $input['start'], $input['end'], $input['days'], $input['purpose'], $input['other'], $input['cid'], CERT_TODAY);
}

/**
 * @return list<array{0: string, 1: string|null}>
 */
function termViolations(callable $call): array
{
    try {
        $call();
    } catch (DomainException $e) {
        return $e->violations === [] ? [[$e->errorCode, null]] : array_map(static fn ($v): array => [$v->code, $v->field], $e->violations);
    }

    return [];
}

function certError(callable $call): string
{
    try {
        $call();
    } catch (DomainException $e) {
        return $e->errorCode.'/'.$e->kind->name;
    }

    return 'no error';
}

function draftOf(?CertificateTerms $terms = null, bool $consent = false): Certificate
{
    return Certificate::restore(
        certUuid(1), certUuid(2), certUuid(3), certUuid(10), $terms ?? terms(), $terms?->cid === null ? null : new CidConsent(certUuid(11), certAt('08:00')),
        certUuid(11), certAt('08:00'), certUuid(11), certAt('08:00'), null, null, null, null, null, null, null, 1,
    );
}

function issuedData(): IssuedData
{
    return new IssuedData('Mariana Lopes', 'Maria Teles', '12345', 'SP', 'Clínica Sorriso Vivo', 'Rua das Flores, 100 - Centro - São Paulo/SP', 'São Paulo', 'SP', '(11) 3456-7890', CERT_TODAY);
}

test('RN-PRO-043: the default certificate is for labour, of the day, with only that day of rest', function (): void {
    $terms = terms();

    expect($terms->attendedOn)->toBe(CERT_TODAY)
        ->and($terms->purpose)->toBe(CertificatePurpose::Work)
        ->and($terms->leaveDays)->toBe(0)
        ->and($terms->startTime)->toBeNull()
        ->and($terms->otherPurpose)->toBeNull()
        ->and($terms->cid)->toBeNull()
        ->and(CertificateText::of($terms, 'Mariana Lopes'))->toBe(
            'Atesto, para fins trabalhistas, que Mariana Lopes esteve em meu consultório em 24/12/2026, para tratamento odontológico. O(a) paciente deverá ficar em repouso no dia 24/12/2026.',
        );
});

test('RN-PRO-043: the text carries the period, the days off and the ICD code', function (): void {
    $terms = terms(['date' => '2026-12-22', 'start' => '08:30', 'end' => '10:00', 'days' => 3, 'purpose' => 'school', 'cid' => ' k08.1 ']);

    expect(CertificateText::of($terms, 'Juliana Prado'))->toBe(
        'Atesto, para fins escolares, que Juliana Prado esteve em meu consultório em 22/12/2026, das 08:30 às 10:00, para tratamento odontológico. O(a) paciente deverá ficar afastado(a) de suas atividades por 3 dias, a partir de 22/12/2026. CID: K08.1.',
    );
    expect(CertificateText::of(terms(['days' => 1]), 'Juliana Prado'))->toContain('por 1 dia, a partir de 24/12/2026.')
        ->and(CertificateText::of(terms(['days' => 90]), 'Juliana Prado'))->toContain('por 90 dias,');
});

test('RN-PRO-043: another purpose brings its own text, up to 100 characters, spaces collapsed', function (): void {
    $terms = terms(['purpose' => 'other', 'other' => "  de  comprovação\n junto ao clube  "]);

    expect($terms->otherPurpose)->toBe('de comprovação junto ao clube')
        ->and(CertificateText::of($terms, 'Mariana Lopes'))->toStartWith('Atesto, para fins de comprovação junto ao clube, que Mariana Lopes')
        ->and(terms(['purpose' => 'school', 'other' => 'ignorado'])->otherPurpose)->toBeNull()
        ->and(terms(['purpose' => 'other', 'other' => str_repeat('a', 100)])->otherPurpose)->toHaveLength(100);
    expect(termViolations(static fn () => terms(['purpose' => 'other', 'other' => '  '])))->toBe([['CERTIFICATE_OTHER_PURPOSE_REQUIRED', 'other_purpose']])
        ->and(termViolations(static fn () => terms(['purpose' => 'other'])))->toBe([['CERTIFICATE_OTHER_PURPOSE_REQUIRED', 'other_purpose']])
        ->and(termViolations(static fn () => terms(['purpose' => 'other', 'other' => str_repeat('a', 101)])))->toBe([['CERTIFICATE_OTHER_PURPOSE_TOO_LONG', 'other_purpose']])
        ->and(termViolations(static fn () => terms(['purpose' => 'sports'])))->toBe([['CERTIFICATE_PURPOSE_INVALID', 'purpose']]);
});

test('RN-PRO-043: every broken term is reported at once', function (): void {
    expect(termViolations(static fn () => terms(['date' => '2026-12-25', 'start' => '25:00', 'end' => '9h', 'days' => 91, 'purpose' => 'x', 'cid' => 'K8'])))->toBe([
        ['CERTIFICATE_DATE_IN_FUTURE', 'date'],
        ['TIME_INVALID', 'start_time'],
        ['TIME_INVALID', 'end_time'],
        ['CERTIFICATE_LEAVE_DAYS_INVALID', 'leave_days'],
        ['CERTIFICATE_PURPOSE_INVALID', 'purpose'],
        ['CERTIFICATE_CID_INVALID', 'cid'],
    ]);
    expect(termViolations(static fn () => terms(['date' => '2026-02-30'])))->toBe([['DATE_INVALID', 'date']])
        ->and(termViolations(static fn () => terms(['date' => ''])))->toBe([['DATE_INVALID', 'date']])
        ->and(termViolations(static fn () => terms(['days' => -1])))->toBe([['CERTIFICATE_LEAVE_DAYS_INVALID', 'leave_days']])
        ->and(terms(['days' => 90])->leaveDays)->toBe(90)
        ->and(terms(['date' => '2026-01-01'])->attendedOn)->toBe('2026-01-01');
});

test('RN-PRO-043: the period has start and end together, the end after the start', function (): void {
    expect(termViolations(static fn () => terms(['start' => '08:00'])))->toBe([['CERTIFICATE_PERIOD_INCOMPLETE', 'end_time']])
        ->and(termViolations(static fn () => terms(['end' => '08:00'])))->toBe([['CERTIFICATE_PERIOD_INCOMPLETE', 'start_time']])
        ->and(termViolations(static fn () => terms(['start' => '10:00', 'end' => '10:00'])))->toBe([['CERTIFICATE_PERIOD_INVALID', 'end_time']])
        ->and(termViolations(static fn () => terms(['start' => '10:00', 'end' => '09:59'])))->toBe([['CERTIFICATE_PERIOD_INVALID', 'end_time']])
        ->and(terms(['start' => ' ', 'end' => ''])->startTime)->toBeNull()
        ->and(terms(['start' => '00:00', 'end' => '23:59'])->endTime)->toBe('23:59')
        ->and(terms(['start' => '19:05', 'end' => '20:00'])->startTime)->toBe('19:05');
});

test('RN-PRO-043: the ICD code is checked only in its form', function (string $cid, ?string $stored): void {
    if ($stored === null) {
        expect(termViolations(static fn () => terms(['cid' => $cid])))->toBe([['CERTIFICATE_CID_INVALID', 'cid']]);
    } else {
        expect(terms(['cid' => $cid])->cid)->toBe($stored);
    }
})->with([
    ['K08', 'K08'],
    ['k08.1', 'K08.1'],
    ['Z00.0', 'Z00.0'],
    ['K0', null],
    ['K08.', null],
    ['K08.12', null],
    ['08K', null],
    ['KK8', null],
]);

test('RN-PRO-043: a blank ICD code is no code', function (): void {
    expect(terms(['cid' => '   '])->cid)->toBeNull();
});

test('RN-PRO-043: with an ICD code, the consent is required and keeps who marked it while the code stays', function (): void {
    expect(certError(static fn () => Certificate::draft(certUuid(1), certUuid(2), certUuid(3), certUuid(10), terms(['cid' => 'K08']), false, certUuid(11), certAt())))
        ->toBe('CERTIFICATE_CID_CONSENT_REQUIRED/BusinessRule');

    $draft = Certificate::draft(certUuid(1), certUuid(2), certUuid(3), certUuid(10), terms(['cid' => 'K08']), true, certUuid(11), certAt());
    expect($draft->cidConsent())->toEqual(new CidConsent(certUuid(11), certAt()));

    $stored = draftOf(terms(['cid' => 'K08']));
    $stored->change(1, certUuid(10), terms(['cid' => 'K08', 'days' => 2]), true, certUuid(12), certAt('09:30'));
    expect($stored->cidConsent())->toEqual(new CidConsent(certUuid(11), certAt('08:00')));

    $stored->change(1, certUuid(10), terms(['cid' => 'K08.1']), true, certUuid(12), certAt('09:40'));
    expect($stored->cidConsent())->toEqual(new CidConsent(certUuid(12), certAt('09:40')));

    $stored->change(1, certUuid(10), terms(), false, certUuid(12), certAt('09:50'));
    expect($stored->cidConsent())->toBeNull()
        ->and(Certificate::draft(certUuid(1), certUuid(2), certUuid(3), certUuid(10), terms(), true, certUuid(11), certAt())->cidConsent())->toBeNull();
});

test('RN-PRO-046: a draft changes freely, Professional included, and keeps who created it', function (): void {
    $draft = draftOf();
    $draft->change(1, certUuid(20), terms(['days' => 2]), false, certUuid(12), certAt('10:00'));

    expect($draft->professionalId())->toEqual(certUuid(20))
        ->and($draft->terms()->leaveDays)->toBe(2)
        ->and($draft->updatedBy())->toEqual(certUuid(12))
        ->and($draft->updatedAt())->toEqual(certAt('10:00'))
        ->and($draft->createdBy())->toEqual(certUuid(11))
        ->and($draft->createdAt())->toEqual(certAt('08:00'))
        ->and($draft->isDraft())->toBeTrue()
        ->and($draft->isIssued())->toBeFalse()
        ->and(certError(static fn () => $draft->change(2, certUuid(20), terms(), false, certUuid(12), certAt())))->toBe('VERSION_CONFLICT/Conflict');
});

test('RN-PRO-046: only the Professional of the certificate issues it, and then it keeps what it prints', function (): void {
    $draft = draftOf();

    expect(certError(static fn () => $draft->issue(1, certUuid(11), issuedData(), certAt())))->toBe('CERTIFICATE_ISSUE_NOT_ALLOWED/NotAllowed')
        ->and(certError(static fn () => $draft->issue(2, certUuid(10), issuedData(), certAt())))->toBe('VERSION_CONFLICT/Conflict')
        ->and($draft->isIssued())->toBeFalse();

    $draft->issue(1, certUuid(10), issuedData(), certAt('11:00'));

    expect($draft->isIssued())->toBeTrue()
        ->and($draft->isDraft())->toBeFalse()
        ->and($draft->issued())->toEqual(issuedData())
        ->and($draft->issuedAt())->toEqual(certAt('11:00'))
        ->and($draft->updatedBy())->toEqual(certUuid(10))
        ->and($draft->updatedAt())->toEqual(certAt('11:00'));
});

test('RN-PRO-049: an issued certificate prints the name it kept, a draft the current one', function (): void {
    $draft = draftOf();
    expect($draft->text('Mariana Lopes Souza'))->toContain('que Mariana Lopes Souza esteve');

    $draft->issue(1, certUuid(10), issuedData(), certAt());
    expect($draft->text('Mariana Lopes Souza'))->toContain('que Mariana Lopes esteve');
});

test('RN-PRO-046: an issued certificate is never changed, removed nor issued again', function (): void {
    $issued = draftOf();
    $issued->issue(1, certUuid(10), issuedData(), certAt());

    expect(certError(static fn () => $issued->change(1, certUuid(10), terms(), false, certUuid(10), certAt())))->toBe('CERTIFICATE_NOT_DRAFT/BusinessRule')
        ->and(certError(static fn () => $issued->remove(1, certUuid(10), certAt())))->toBe('CERTIFICATE_NOT_DRAFT/BusinessRule')
        ->and(certError(static fn () => $issued->issue(1, certUuid(10), issuedData(), certAt())))->toBe('CERTIFICATE_NOT_DRAFT/BusinessRule');
});

test('RN-PRO-046: a draft is removed without a reason; it is never annulled', function (): void {
    $draft = draftOf();

    expect(certError(static fn () => $draft->annul(1, certUuid(10), false, new ChangeReason('Erro.'), certAt())))->toBe('CERTIFICATE_NOT_ISSUED/BusinessRule')
        ->and(certError(static fn () => $draft->remove(2, certUuid(12), certAt())))->toBe('VERSION_CONFLICT/Conflict');

    $draft->remove(1, certUuid(12), certAt('10:00'));

    expect($draft->isRemoved())->toBeTrue()
        ->and($draft->removedBy())->toEqual(certUuid(12))
        ->and($draft->removedAt())->toEqual(certAt('10:00'));
});

test('RN-PRO-046: the Professional of the certificate or the titular annuls it with a reason, once', function (): void {
    $issued = draftOf();
    $issued->issue(1, certUuid(10), issuedData(), certAt());

    expect(certError(static fn () => $issued->annul(1, certUuid(12), false, new ChangeReason('Erro.'), certAt())))->toBe('CERTIFICATE_ANNUL_NOT_ALLOWED/NotAllowed')
        ->and(certError(static fn () => $issued->annul(2, certUuid(10), false, new ChangeReason('Erro.'), certAt())))->toBe('VERSION_CONFLICT/Conflict');

    $byTitular = clone $issued;
    $byTitular->annul(1, certUuid(12), true, new ChangeReason('Data errada.'), certAt('12:00'));
    expect($byTitular->isAnnulled())->toBeTrue()
        ->and($byTitular->annulledBy())->toEqual(certUuid(12))
        ->and($byTitular->annulledAt())->toEqual(certAt('12:00'))
        ->and($byTitular->annulReason()?->value)->toBe('Data errada.');

    $issued->annul(1, certUuid(10), false, new ChangeReason('Paciente errado.'), certAt());
    expect($issued->isAnnulled())->toBeTrue()
        ->and(certError(static fn () => $issued->annul(1, certUuid(10), false, new ChangeReason('De novo.'), certAt())))->toBe('CERTIFICATE_ANNULLED/BusinessRule');
});

test('CA-PRO-005: what an issued document prints needs the CRO/UF of the Professional', function (): void {
    $data = issuedData();

    expect(certError(static fn () => new IssuedData('Mariana Lopes', 'Rui Almeida', ' ', 'SP', 'Clínica', 'Rua', 'São Paulo', 'SP', null, CERT_TODAY)))->toBe('PROFESSIONAL_LICENSE_REQUIRED/BusinessRule')
        ->and(certError(static fn () => new IssuedData('Mariana Lopes', 'Rui Almeida', '123', '', 'Clínica', 'Rua', 'São Paulo', 'SP', null, CERT_TODAY)))->toBe('PROFESSIONAL_LICENSE_REQUIRED/BusinessRule')
        ->and(IssuedData::fromArray($data->toArray()))->toEqual($data)
        ->and(IssuedData::fromArray([...$data->toArray(), 'clinic_phone' => null])->clinicPhone)->toBeNull()
        ->and($data->toArray())->toBe([
            'patient_name' => 'Mariana Lopes',
            'professional_name' => 'Maria Teles',
            'license_number' => '12345',
            'license_state' => 'SP',
            'clinic_name' => 'Clínica Sorriso Vivo',
            'clinic_address' => 'Rua das Flores, 100 - Centro - São Paulo/SP',
            'clinic_city' => 'São Paulo',
            'clinic_state' => 'SP',
            'clinic_phone' => '(11) 3456-7890',
            'document_date' => CERT_TODAY,
        ]);
});

test('RN-PRO-043: blanks mean the defaults, and typed values are trimmed', function (): void {
    $terms = terms(['purpose' => '', 'start' => ' 08:00 ', 'end' => '09:00 ']);

    expect($terms->purpose)->toBe(CertificatePurpose::Work)
        ->and($terms->startTime)->toBe('08:00')
        ->and($terms->endTime)->toBe('09:00')
        ->and(termViolations(static fn () => terms(['date' => 'ontem'])))->toBe([['DATE_INVALID', 'date']])
        ->and(termViolations(static fn () => terms(['start' => '25:00', 'end' => '10:00'])))->toBe([['TIME_INVALID', 'start_time']])
        ->and(termViolations(static fn () => terms(['start' => '08:00', 'end' => '7h'])))->toBe([['TIME_INVALID', 'end_time']]);
});

test('CA-PRO-005: a CRO/UF made only of spaces is no CRO/UF', function (): void {
    expect(certError(static fn () => new IssuedData('Mariana Lopes', 'Rui Almeida', '54321', '  ', 'Clínica', 'Rua', 'São Paulo', 'SP', null, CERT_TODAY)))->toBe('PROFESSIONAL_LICENSE_REQUIRED/BusinessRule');
});
