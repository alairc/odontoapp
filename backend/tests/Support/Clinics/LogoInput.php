<?php

declare(strict_types=1);

namespace Tests\Support\Clinics;

use Illuminate\Http\UploadedFile;
use OdontoApp\Clinics\Application\Logo\IssueClinicLogoLink;
use OdontoApp\Clinics\Domain\Logo\ClinicLogo;
use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\Clinics\Domain\Logo\LogoType;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\Tenancy\InTenant;

/** Clinic logos for tests: images to send, and a logo stored straight through the repository. */
final class LogoInput
{
    public static function upload(?string $bytes = null, string $name = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes ?? ExamFileInput::png());
    }

    /** A PNG logo of the clinic, with its object in storage. */
    public static function stored(Uuid $clinicId, Uuid $by): ClinicLogo
    {
        $clock = app(Clock::class);
        $logo = ClinicLogo::upload(Uuid::generate($clock), $clinicId, LogoType::Png, strlen(ExamFileInput::png()), $by, $clock->now());

        InTenant::run($clinicId, static function () use ($logo): void {
            $stream = fopen('php://memory', 'r+b');
            fwrite($stream, ExamFileInput::png());
            rewind($stream);
            app(FileStorage::class)->put($logo->storageKey(), $stream, 'image/png');
            app(ClinicLogoRepository::class)->replace($logo);
        });

        return $logo;
    }

    /**
     * The query of a valid link to the logo.
     *
     * @return array{expires: string, signature: string}
     */
    public static function link(Uuid $logoId): array
    {
        $link = app(SignedLinks::class)->sign(IssueClinicLogoLink::resource($logoId));

        return ['expires' => (string) $link->expires, 'signature' => $link->signature];
    }
}
