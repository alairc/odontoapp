<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\ClinicalRecords\Application\Anamnesis\AnamnesisLinkSettings;
use OdontoApp\ClinicalRecords\Application\Anamnesis\CurrentPatientAlerts;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkLocator;
use OdontoApp\ClinicalRecords\Application\Anamnesis\Port\AnamnesisLinkMailer;
use OdontoApp\ClinicalRecords\Application\Documents\Port\DocumentSheets;
use OdontoApp\ClinicalRecords\Application\Exams\SeedDefaultExamGroups;
use OdontoApp\ClinicalRecords\Application\Templates\SeedDefaultNoteTemplates;
use OdontoApp\ClinicalRecords\Contracts\ExamStorage;
use OdontoApp\ClinicalRecords\Contracts\PatientAlerts;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateRepository;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuotas;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageUsage;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionRepository;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Documents\BladeDocumentSheets;
use OdontoApp\ClinicalRecords\Infrastructure\Exams\ClinicExamStorage;
use OdontoApp\ClinicalRecords\Infrastructure\Exams\PlanExamStorageQuotas;
use OdontoApp\ClinicalRecords\Infrastructure\Mail\MailAnamnesisLinkMailer;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisLinkLocator;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresCertificateRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamFileRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamGroupRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamRequestRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamStorageUsage;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresNoteTemplateRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresPrescriptionRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresPrescriptionTemplateRepository;
use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;

/** Wiring of the ClinicalRecords module (ADR-0001 §8). */
final class ClinicalRecordsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ClinicalNoteRepository::class => PostgresClinicalNoteRepository::class,
        AnamnesisRepository::class => PostgresAnamnesisRepository::class,
        AnamnesisLinkRepository::class => PostgresAnamnesisLinkRepository::class,
        AnamnesisLinkLocator::class => PostgresAnamnesisLinkLocator::class,
        AnamnesisLinkMailer::class => MailAnamnesisLinkMailer::class,
        PatientAlerts::class => CurrentPatientAlerts::class,
        NoteTemplateRepository::class => PostgresNoteTemplateRepository::class,
        PrescriptionTemplateRepository::class => PostgresPrescriptionTemplateRepository::class,
        ExamGroupRepository::class => PostgresExamGroupRepository::class,
        ExamRequestRepository::class => PostgresExamRequestRepository::class,
        CertificateRepository::class => PostgresCertificateRepository::class,
        PrescriptionRepository::class => PostgresPrescriptionRepository::class,
        ExamFileRepository::class => PostgresExamFileRepository::class,
        ExamStorageUsage::class => PostgresExamStorageUsage::class,
        DocumentSheets::class => BladeDocumentSheets::class,
    ];

    /** Requests a minute, per IP, to the page of an anamnesis link (RN-PRO-016, D-081). */
    public const int LINK_REQUESTS_PER_MINUTE = 30;

    public function register(): void
    {
        $this->app->singleton(AnamnesisLinkSettings::class, static fn (Application $app): AnamnesisLinkSettings => new AnamnesisLinkSettings(
            (int) $app->make('config')->get('clinical.anamnesis_link_hours'),
            (string) $app->make('config')->get('app.url'),
        ));
        $this->app->singleton(ExamStorage::class, ClinicExamStorage::class);
        $this->app->singleton(ExamStorageQuotas::class, static fn (Application $app): PlanExamStorageQuotas => new PlanExamStorageQuotas(
            $app->make(ClinicLimits::class),
            (int) $app->make('config')->get('clinical.exam_storage_bytes'),
        ));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Documents/views', BladeDocumentSheets::VIEWS);
        RateLimiter::for('anamnesis-link', static fn (Request $request): Limit => Limit::perMinute(self::LINK_REQUESTS_PER_MINUTE)->by((string) $request->ip()));
        $this->app->make(EventSubscriptions::class)->subscribe(ClinicRegistered::name(), SeedDefaultNoteTemplates::class);
        $this->app->make(EventSubscriptions::class)->subscribe(ClinicRegistered::name(), SeedDefaultExamGroups::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
