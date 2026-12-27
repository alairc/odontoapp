<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use Illuminate\Http\UploadedFile;
use OdontoApp\ClinicalRecords\Application\Exams\IssueExamFileLink;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFile;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileType;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\FileName;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Exam result files for tests: the first bytes of each accepted type, and files stored straight through the repositories. */
final class ExamFileInput
{
    /** A real 1×1 PNG. */
    public const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public static function png(): string
    {
        return (string) base64_decode(self::PNG_BASE64, true);
    }

    public static function jpeg(): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00".str_repeat("\x00", 64)."\xFF\xD9";
    }

    public static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    }

    public static function dicom(): string
    {
        return str_repeat("\x00", 128).'DICM'."\x02\x00\x00\x00UL\x04\x00\xC8\x00\x00\x00";
    }

    /** A HEIC header: "ftyp" box with the major brand "heic". */
    public static function heic(): string
    {
        return "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\x00", 32);
    }

    public static function upload(string $name = 'panoramica.png', ?string $bytes = null): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes ?? self::png());
    }

    /** A PNG stored as a result of the request, which gains it (result_files + 1). */
    public static function stored(Uuid $clinicId, Uuid $requestId, Uuid $by, string $name = 'panoramica.png'): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $requestId, $by, $name, $id): void {
            $request = app(ExamRequestRepository::class)->get($requestId);
            $file = ExamFile::upload($id, $clinicId, $requestId, $request->patientId(), ExamFileType::Png, new FileName($name), strlen(self::png()), $by, $clock->now());
            $stream = fopen('php://memory', 'r+b');
            fwrite($stream, self::png());
            rewind($stream);
            app(FileStorage::class)->put($file->storageKey(), $stream, 'image/png');
            $request->attachResult();
            app(ExamRequestRepository::class)->save($request);
            app(ExamFileRepository::class)->save($file);
        });

        return $id;
    }

    /**
     * The query of a valid link to the file.
     *
     * @return array{expires: string, signature: string}
     */
    public static function link(Uuid $fileId): array
    {
        $link = app(SignedLinks::class)->sign(IssueExamFileLink::resource($fileId));

        return ['expires' => (string) $link->expires, 'signature' => $link->signature];
    }
}
