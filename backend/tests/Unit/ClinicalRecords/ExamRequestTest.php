<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequest;
use OdontoApp\ClinicalRecords\Domain\Exams\RequestedExam;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestNote;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

mutates(ExamRequest::class, RequestedExam::class, RequestDate::class, RequestNote::class);

function requestUuid(int $n): Uuid
{
    return new Uuid(sprintf('01940000-0000-7000-8000-%012d', $n));
}

function requestedExam(int $n): RequestedExam
{
    return new RequestedExam(requestUuid($n), CatalogName::exam("Radiografia {$n}"));
}

function requestError(callable $call): string
{
    try {
        $call();
    } catch (DomainException $e) {
        return $e->errorCode;
    }

    return 'no error';
}

/** A stored request (version 1) with the given result files. */
function storedRequest(int $resultFiles = 0): ExamRequest
{
    return ExamRequest::restore(
        requestUuid(900), requestUuid(901), requestUuid(902), requestUuid(903),
        RequestDate::stored('2026-12-20'), [requestedExam(1)], null, requestUuid(904),
        new DateTimeImmutable('2026-12-20 12:00:00+00:00'), $resultFiles, null, null, null, null, null, 1,
    );
}

test('RN-PRO-021: the day of a request is a real day, today or before (D-082)', function (): void {
    expect((new RequestDate('2026-12-24', '2026-12-24'))->value)->toBe('2026-12-24')
        ->and((new RequestDate('2025-01-31', '2026-12-24'))->value)->toBe('2025-01-31')
        ->and(requestError(fn () => new RequestDate('2026-12-25', '2026-12-24')))->toBe('EXAM_REQUEST_DATE_IN_FUTURE')
        ->and(requestError(fn () => new RequestDate('2026-02-30', '2026-12-24')))->toBe('DATE_INVALID')
        ->and(requestError(fn () => new RequestDate('24/12/2026', '2026-12-24')))->toBe('DATE_INVALID')
        ->and(requestError(fn () => new RequestDate('', '2026-12-24')))->toBe('DATE_INVALID')
        ->and(RequestDate::stored('2030-01-01')->value)->toBe('2030-01-01');
});

test('RN-PRO-021: the note is optional, keeps its lines, and has at most 1,000 characters', function (): void {
    expect(RequestNote::fromInput(null))->toBeNull()
        ->and(RequestNote::fromInput(" \r\n "))->toBeNull()
        ->and(RequestNote::fromInput("  Em jejum.\r\nTrazer exames anteriores.  ")?->value)->toBe("Em jejum.\nTrazer exames anteriores.")
        ->and(RequestNote::fromInput(str_repeat('é', 1000))?->value)->toBe(str_repeat('é', 1000))
        ->and(requestError(fn () => RequestNote::fromInput(str_repeat('é', 1001))))->toBe('EXAM_REQUEST_NOTE_TOO_LONG');
});

test('RN-PRO-021: a request has at least one exam, at most 50, none twice, in the order marked', function (): void {
    $exams = [requestedExam(3), requestedExam(1), requestedExam(2)];
    $request = ExamRequest::request(requestUuid(1), requestUuid(2), requestUuid(3), requestUuid(4), RequestDate::stored('2026-12-20'), $exams, null, requestUuid(5), new DateTimeImmutable('2026-12-20 12:00:00+00:00'));

    expect($request->exams())->toBe($exams)
        ->and($request->version())->toBe(0)
        ->and($request->resultFiles())->toBe(0)
        ->and($request->isAnnulled())->toBeFalse()
        ->and($request->isRemoved())->toBeFalse()
        ->and(ExamRequest::checkExams(array_map(requestedExam(...), range(1, 50))))->toHaveCount(50)
        ->and(requestError(fn () => ExamRequest::checkExams([])))->toBe('EXAM_REQUEST_EXAMS_REQUIRED')
        ->and(requestError(fn () => ExamRequest::checkExams(array_map(requestedExam(...), range(1, 51)))))->toBe('EXAM_REQUEST_EXAMS_LIMIT')
        ->and(requestError(fn () => ExamRequest::checkExams([requestedExam(1), requestedExam(2), requestedExam(1)])))->toBe('EXAM_REQUEST_EXAM_REPEATED')
        ->and(requestError(fn () => ExamRequest::request(requestUuid(1), requestUuid(2), requestUuid(3), requestUuid(4), RequestDate::stored('2026-12-20'), [], null, requestUuid(5), new DateTimeImmutable)))->toBe('EXAM_REQUEST_EXAMS_REQUIRED');
});

test('RN-PRO-023: a request without results is removed, without a reason; one with results is not', function (): void {
    $request = storedRequest();
    $at = new DateTimeImmutable('2026-12-21 10:00:00+00:00');

    expect(requestError(fn () => $request->remove(2, requestUuid(7), $at)))->toBe('VERSION_CONFLICT');

    $request->remove(1, requestUuid(7), $at);

    expect($request->isRemoved())->toBeTrue()
        ->and($request->removedBy()?->value)->toBe(requestUuid(7)->value)
        ->and($request->removedAt())->toBe($at)
        ->and($request->isAnnulled())->toBeFalse()
        ->and(requestError(fn () => storedRequest(1)->remove(1, requestUuid(7), $at)))->toBe('EXAM_REQUEST_HAS_RESULTS');
});

test('RN-PRO-023: a request with results is annulled with a reason, once; one without results is removed instead', function (): void {
    $request = storedRequest(2);
    $at = new DateTimeImmutable('2026-12-21 10:00:00+00:00');
    $reason = new ChangeReason('Solicitada para o paciente errado.');

    expect(requestError(fn () => $request->annul(3, requestUuid(7), $reason, $at)))->toBe('VERSION_CONFLICT');

    $request->annul(1, requestUuid(7), $reason, $at);

    expect($request->isAnnulled())->toBeTrue()
        ->and($request->annulledBy()?->value)->toBe(requestUuid(7)->value)
        ->and($request->annulledAt())->toBe($at)
        ->and($request->annulReason())->toBe($reason)
        ->and($request->hasResults())->toBeTrue()
        ->and(requestError(fn () => $request->annul(1, requestUuid(7), $reason, $at)))->toBe('EXAM_REQUEST_ANNULLED')
        ->and(requestError(fn () => $request->remove(1, requestUuid(7), $at)))->toBe('EXAM_REQUEST_ANNULLED')
        ->and(requestError(fn () => storedRequest()->annul(1, requestUuid(7), $reason, $at)))->toBe('EXAM_REQUEST_WITHOUT_RESULTS');
});

test('RN-PRO-031: a request counts its files; an annulled one takes and loses none (D-082, T-210)', function (): void {
    $request = storedRequest(0);
    $request->attachResult();
    $request->attachResult();

    expect($request->resultFiles())->toBe(2)
        ->and($request->version())->toBe(1);

    $request->detachResult();
    expect($request->resultFiles())->toBe(1);

    $empty = storedRequest(0);
    $empty->detachResult();
    expect($empty->resultFiles())->toBe(0);

    $annulled = storedRequest(1);
    $annulled->annul(1, requestUuid(7), new ChangeReason('Paciente errado.'), new DateTimeImmutable);

    expect(requestError(fn () => $annulled->attachResult()))->toBe('EXAM_REQUEST_ANNULLED')
        ->and(requestError(fn () => $annulled->detachResult()))->toBe('EXAM_REQUEST_ANNULLED')
        ->and($annulled->resultFiles())->toBe(1);
});
