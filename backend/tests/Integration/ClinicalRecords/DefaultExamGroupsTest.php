<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Application\Exams\SeedDefaultExamGroups;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\Shared\Infrastructure\Messaging\InboxGuard;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Tenancy\InTenant;

/*
 * A new clinic starts with the legacy's exam groups, without exams, editable
 * like any other (D-082, RN-IAM-004), through clinics.clinic_registered.v1.
 * Tests use the sync queue, so the relay delivers at once.
 */

mutates(SeedDefaultExamGroups::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo'));
    $this->groups = static fn (Uuid $clinic): array => InTenant::run($clinic, static fn (): array => array_map(
        static fn (ExamGroup $group): array => [$group->name()->value, count($group->exams())],
        app(ExamGroupRepository::class)->all(),
    ));
});

test('D-082: a registered clinic receives the five exam groups of the legacy, empty', function (): void {
    expect(app(EventSubscriptions::class)->consumersOf(ClinicRegistered::name()))->toContain(SeedDefaultExamGroups::class);

    $clinic = ClinicInput::register(ClinicInput::company());
    app(OutboxRelay::class)->relay(100);

    expect(($this->groups)($clinic))->toBe([
        ['Cirúrgico', 0],
        ['Digitalizações', 0],
        ['Fotografias', 0],
        ['Radiografias', 0],
        ['Tomografia', 0],
    ]);
});

test('D-082: the default groups come once, even when the event arrives again, and never over groups the clinic already has', function (): void {
    $clinic = Uuid::generate(app(Clock::class));
    $message = new IntegrationMessage(Uuid::generate(app(Clock::class)), ClinicRegistered::name(), $clinic, app(Clock::class)->now(), []);
    $deliver = static fn (IntegrationMessage $message) => InTenant::run($clinic, static fn () => app(InboxGuard::class)->handle(
        SeedDefaultExamGroups::class,
        $message,
        static fn () => app(SeedDefaultExamGroups::class)->handle($message),
    ));

    $deliver($message);
    $deliver($message);
    expect(($this->groups)($clinic))->toHaveCount(5);

    $other = Uuid::generate(app(Clock::class));
    ExamCatalogInput::stored($other, 'Modelos', ['Modelo de estudo' => true]);
    InTenant::run($other, static fn () => app(SeedDefaultExamGroups::class)->handle(new IntegrationMessage(Uuid::generate(app(Clock::class)), ClinicRegistered::name(), $other, app(Clock::class)->now(), [])));

    expect(($this->groups)($other))->toBe([['Modelos', 1]]);
});
