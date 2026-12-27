<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\ClinicalRecords\Application\Templates\SeedDefaultNoteTemplates;
use OdontoApp\ClinicalRecords\Domain\Templates\DefaultNoteTemplates;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\Shared\Infrastructure\Messaging\InboxGuard;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use Tests\Support\ClinicalRecords\TemplateInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Tenancy\InTenant;

/*
 * A new clinic starts with the legacy's default evolution templates, editable
 * like any other (RN-PRO-003, D-080), through clinics.clinic_registered.v1.
 * Tests use the sync queue, so the relay delivers at once.
 */

mutates(SeedDefaultNoteTemplates::class, DefaultNoteTemplates::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo'));
    $this->names = static fn (Uuid $clinic): array => InTenant::run($clinic, static fn (): array => array_map(
        static fn (NoteTemplateCategory $category): string => $category->name()->value,
        app(NoteTemplateRepository::class)->all(),
    ));
});

test('RN-PRO-003: a registered clinic receives the default categories and phrases of the legacy (D-080)', function (): void {
    expect(app(EventSubscriptions::class)->consumersOf(ClinicRegistered::name()))->toContain(SeedDefaultNoteTemplates::class);

    $clinic = ClinicInput::register(ClinicInput::company());
    app(OutboxRelay::class)->relay(100);

    $categories = InTenant::run($clinic, static fn (): array => app(NoteTemplateRepository::class)->all());
    $stored = [];

    foreach ($categories as $category) {
        $stored[$category->name()->value] = array_map(static fn ($phrase): string => $phrase->value, $category->phrases());
    }

    $expected = DefaultNoteTemplates::all();
    ksort($expected);
    ksort($stored);

    expect($stored)->toBe($expected)
        ->and(count($categories))->toBe(12)
        ->and($stored['Endodontia'][0])->toBe('Abscesso endodôntico')
        ->and(array_sum(array_map('count', $stored)))->toBe(116);
});

test('RN-PRO-003: the default templates come once, even when the event arrives again, and never over templates the clinic already has', function (): void {
    $clinic = Uuid::generate(app(Clock::class));
    $message = new IntegrationMessage(Uuid::generate(app(Clock::class)), ClinicRegistered::name(), $clinic, app(Clock::class)->now(), []);
    $deliver = static fn (IntegrationMessage $message) => InTenant::run($clinic, static fn () => app(InboxGuard::class)->handle(
        SeedDefaultNoteTemplates::class,
        $message,
        static fn () => app(SeedDefaultNoteTemplates::class)->handle($message),
    ));

    $deliver($message);
    $deliver($message);
    expect(($this->names)($clinic))->toHaveCount(12);

    $other = Uuid::generate(app(Clock::class));
    TemplateInput::stored($other, 'Minha categoria', ['Minha frase.']);
    InTenant::run($other, static fn () => app(SeedDefaultNoteTemplates::class)->handle(new IntegrationMessage(Uuid::generate(app(Clock::class)), ClinicRegistered::name(), $other, app(Clock::class)->now(), [])));

    expect(($this->names)($other))->toBe(['Minha categoria'])
        ->and(InTenant::run($clinic, static fn () => DB::table('clinical.note_template_phrases')->count()))->toBe(116);
});
