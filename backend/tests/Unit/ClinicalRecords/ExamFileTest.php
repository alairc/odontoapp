<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Domain\Exams\ExamFile;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileType;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuota;
use OdontoApp\ClinicalRecords\Domain\ValueObject\FileName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamFileInput;

mutates(ExamFile::class, ExamFileType::class, ExamStorageQuota::class, FileName::class);

function fileUuid(int $n): Uuid
{
    return new Uuid(sprintf('01940000-0000-7000-8000-%012d', $n));
}

function fileError(callable $call): DomainException|string
{
    try {
        $call();
    } catch (DomainException $e) {
        return $e;
    }

    return 'no error';
}

test('RN-PRO-031: the type comes from the first bytes, not from the name', function (): void {
    expect(ExamFileType::detect(ExamFileInput::png()))->toBe(ExamFileType::Png)
        ->and(ExamFileType::detect(ExamFileInput::jpeg()))->toBe(ExamFileType::Jpeg)
        ->and(ExamFileType::detect(ExamFileInput::pdf()))->toBe(ExamFileType::Pdf)
        ->and(ExamFileType::detect(ExamFileInput::dicom()))->toBe(ExamFileType::Dicom)
        ->and(ExamFileType::detect(ExamFileInput::heic()))->toBe(ExamFileType::Heic)
        ->and(ExamFileType::detect("\x00\x00\x00\x1CftypM4A \x00\x00\x00\x00isomheix".str_repeat("\x00", 16)))->toBe(ExamFileType::Heic)
        ->and(ExamFileType::detect("\x00\x00\x00\x14ftypisom\x00\x00\x00\x00isom".str_repeat("\x00", 8).'heic'))->toBeNull()
        ->and(ExamFileType::detect("\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00isommp42"))->toBeNull()
        ->and(ExamFileType::detect('MZ'.str_repeat("\x00", 200)))->toBeNull()
        ->and(ExamFileType::detect('PNG não é'))->toBeNull()
        ->and(ExamFileType::detect(''))->toBeNull()
        ->and(ExamFileType::detect(str_repeat("\x00", 127).'DICM'))->toBeNull()
        ->and(ExamFileType::HEAD_BYTES)->toBe(512);
});

test('RN-PRO-032: only JPEG and PNG have a thumbnail; PDF opens in the browser too; HEIC and DICOM are downloaded (D-078)', function (): void {
    expect(array_map(static fn (ExamFileType $type): array => [$type->mediaType(), $type->previewable(), $type->inline()], ExamFileType::cases()))->toBe([
        ['image/jpeg', true, true],
        ['image/png', true, true],
        ['image/heic', false, false],
        ['application/pdf', false, true],
        ['application/dicom', false, false],
    ]);
});

test('RN-PRO-031: a file has 1 byte to 50 MB', function (): void {
    $upload = static fn (int $size): ExamFile => ExamFile::upload(fileUuid(1), fileUuid(2), fileUuid(3), fileUuid(4), ExamFileType::Pdf, new FileName('laudo.pdf'), $size, fileUuid(5), new DateTimeImmutable('2026-12-24 12:00:00+00:00'));

    expect($upload(1)->sizeBytes())->toBe(1)
        ->and($upload(52_428_800)->sizeBytes())->toBe(52_428_800)
        ->and(fileError(fn () => $upload(0))->errorCode)->toBe('EXAM_FILE_EMPTY')
        ->and(fileError(fn () => $upload(52_428_801))->errorCode)->toBe('EXAM_FILE_TOO_LARGE')
        ->and((string) $upload(10)->storageKey())->toBe(fileUuid(2)->value.'/clinical-records/exam-files/'.fileUuid(1)->value);
});

test('RN-PRO-033: removing a file is logical: who and when are kept', function (): void {
    $file = ExamFile::upload(fileUuid(1), fileUuid(2), fileUuid(3), fileUuid(4), ExamFileType::Png, new FileName('foto.png'), 10, fileUuid(5), new DateTimeImmutable('2026-12-24 12:00:00+00:00'));
    $at = new DateTimeImmutable('2026-12-24 13:00:00+00:00');

    expect($file->isRemoved())->toBeFalse();
    $file->remove(fileUuid(6), $at);

    expect($file->isRemoved())->toBeTrue()
        ->and($file->removedBy()?->value)->toBe(fileUuid(6)->value)
        ->and($file->removedAt())->toBe($at);
});

test('RN-PRO-031: the name from the device is made safe: no folders, no control characters, at most 200 characters', function (): void {
    expect((new FileName('  Panorâmica  Maria.png '))->value)->toBe('Panorâmica Maria.png')
        ->and((new FileName('C:\\fotos\\..\\raio-x.jpg'))->value)->toBe('raio-x.jpg')
        ->and((new FileName("../../etc/pass\x00wd\n.pdf"))->value)->toBe('passwd.pdf')
        ->and((new FileName('...'))->value)->toBe('arquivo')
        ->and((new FileName(''))->value)->toBe('arquivo')
        ->and((new FileName(str_repeat('é', 200)))->value)->toBe(str_repeat('é', 200))
        ->and((new FileName(str_repeat('é', 300).'.dcm'))->value)->toBe(str_repeat('é', 196).'.dcm')
        ->and((new FileName(str_repeat('a', 250)))->value)->toBe(str_repeat('a', 200))
        ->and((new FileName(str_repeat('a', 250).'.extensaolonga'))->value)->toBe(str_repeat('a', 200))
        ->and((new FileName('X'.str_repeat('é', 299).'.dcm'))->value)->toBe('X'.str_repeat('é', 195).'.dcm')
        ->and((new FileName(str_repeat('a', 250).'.123456789'))->value)->toBe(str_repeat('a', 190).'.123456789')
        ->and((new FileName(str_repeat('a', 195).' '.str_repeat('b', 100).'.dcm'))->value)->toBe(str_repeat('a', 195).'.dcm');
});

test('RN-PRO-034: the quota refuses a file that would pass the limit, saying the limit in GB (D-082)', function (): void {
    $quota = new ExamStorageQuota(5 * 1_073_741_824);
    $quota->assertFits(5 * 1_073_741_824 - 100, 100);

    $error = fileError(fn () => $quota->assertFits(5 * 1_073_741_824 - 100, 101));

    expect($error->errorCode)->toBe('PLAN_LIMIT_REACHED')
        ->and($error->getMessage())->toBe('O armazenamento de exames da clínica chegou ao limite de 5 GB. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano.')
        ->and($error->reasons[0]->toArray())->toBe([
            'code' => 'PLAN_LIMIT_REACHED',
            'message' => 'O armazenamento de exames da clínica chegou ao limite de 5 GB. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano.',
            'limit' => 'exam_storage',
            'limit_bytes' => '5368709120',
        ])
        ->and((new ExamStorageQuota(2_684_354_560))->describe())->toBe('2,5 GB')
        ->and((new ExamStorageQuota(1_073_741_824 * 20))->describe())->toBe('20 GB');
});

test('RN-PRO-034: a quota is positive', function (): void {
    expect(fn () => new ExamStorageQuota(0))->toThrow(InvalidArgumentException::class);
    expect((new ExamStorageQuota(1))->limitBytes)->toBe(1);
});

test('RN-ASS-009: the quota of a plan is in GB; without a limit every file fits', function (): void {
    expect(ExamStorageQuota::ofGigabytes(20)->limitBytes)->toBe(20 * 1_073_741_824)
        ->and(ExamStorageQuota::ofGigabytes(null)->limitBytes)->toBeNull()
        ->and(ExamStorageQuota::ofGigabytes(null)->describe())->toBeNull();

    ExamStorageQuota::ofGigabytes(null)->assertFits(PHP_INT_MAX - 1, 1);
});
