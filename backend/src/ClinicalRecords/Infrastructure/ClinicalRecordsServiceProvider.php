<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use OdontoApp\ClinicalRecords\Application\Templates\SeedDefaultNoteTemplates;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresNoteTemplateRepository;
use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;

/** Wiring of the ClinicalRecords module (ADR-0001 §8). */
final class ClinicalRecordsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        ClinicalNoteRepository::class => PostgresClinicalNoteRepository::class,
        AnamnesisRepository::class => PostgresAnamnesisRepository::class,
        NoteTemplateRepository::class => PostgresNoteTemplateRepository::class,
    ];

    public function boot(): void
    {
        $this->app->make(EventSubscriptions::class)->subscribe(ClinicRegistered::name(), SeedDefaultNoteTemplates::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/../Interfaces/Http/routes.php');
        }
    }
}
