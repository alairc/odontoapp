<?php

declare(strict_types=1);
use OdontoApp\Backoffice\Infrastructure\BackofficeServiceProvider;
use OdontoApp\Catalog\Infrastructure\CatalogServiceProvider;
use OdontoApp\ClinicalRecords\Infrastructure\ClinicalRecordsServiceProvider;
use OdontoApp\Clinics\Infrastructure\ClinicsServiceProvider;
use OdontoApp\IdentityAccess\Infrastructure\IdentityAccessServiceProvider;
use OdontoApp\Notifications\Infrastructure\NotificationsServiceProvider;
use OdontoApp\Patients\Infrastructure\PatientsServiceProvider;
use OdontoApp\Receivables\Infrastructure\ReceivablesServiceProvider;
use OdontoApp\Reporting\Infrastructure\ReportingServiceProvider;
use OdontoApp\Scheduling\Infrastructure\SchedulingServiceProvider;
use OdontoApp\Shared\Infrastructure\SharedServiceProvider;
use OdontoApp\Subscriptions\Infrastructure\SubscriptionsServiceProvider;
use OdontoApp\TreatmentPlans\Infrastructure\TreatmentPlansServiceProvider;

/*
| Modules of the modular monolith (ADR-0001 §8).
|
| This list drives:
| - the architecture tests (tests/Architecture), generated per module;
| - the database search_path (config/database.php);
| - provider and migration loading (App\Providers\ModulesServiceProvider).
|
| Each entry: namespace OdontoApp\<Name>, code in src/<Name>/, PostgreSQL schema
| <schema>, migrations in src/<Name>/Infrastructure/Migrations, and an optional
| service provider class.
|
| A module is added here in the same change that creates src/<Name>/. The planned
| modules and their schemas are in ADR-0001 §2. This file must stay a plain array:
| no env(), no helpers, so the architecture suite can read it without Laravel.
*/

return [

    // Technical, cross-cutting primitives only (ADR-0001 §6). Business modules may
    // depend on it; it never depends on them.
    'shared' => [
        'name' => 'Shared',
        'schema' => 'shared',
        'provider' => SharedServiceProvider::class,
    ],

    // Business modules (bounded contexts), in build order.
    'modules' => [
        // Records and sends the e-mails without secrets of the other modules (ADR-0012).
        'Notifications' => ['schema' => 'notifications', 'provider' => NotificationsServiceProvider::class],
        'Clinics' => ['schema' => 'clinics', 'provider' => ClinicsServiceProvider::class],
        'IdentityAccess' => ['schema' => 'identity', 'provider' => IdentityAccessServiceProvider::class],
        'Patients' => ['schema' => 'patients', 'provider' => PatientsServiceProvider::class],
        'Scheduling' => ['schema' => 'scheduling', 'provider' => SchedulingServiceProvider::class],
        'ClinicalRecords' => ['schema' => 'clinical', 'provider' => ClinicalRecordsServiceProvider::class],
        'Catalog' => ['schema' => 'catalog', 'provider' => CatalogServiceProvider::class],
        'TreatmentPlans' => ['schema' => 'treatment', 'provider' => TreatmentPlansServiceProvider::class],
        'Receivables' => ['schema' => 'receivables', 'provider' => ReceivablesServiceProvider::class],
        // Reads the other modules by contract, without projections (ADR-0018).
        'Reporting' => ['schema' => 'reporting', 'provider' => ReportingServiceProvider::class],
        // Plans of the platform and the subscription of each account (ADR-0013).
        'Subscriptions' => ['schema' => 'subscriptions', 'provider' => SubscriptionsServiceProvider::class],
        // Operators and audit of the backoffice, on the odonto_backoffice role (ADR-0016).
        'Backoffice' => ['schema' => 'backoffice', 'provider' => BackofficeServiceProvider::class],
    ],

];
