<?php

declare(strict_types=1);

use OdontoApp\Catalog\Application\SeedDefaultCatalog;
use OdontoApp\Catalog\Domain\DefaultCatalog;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Clinics\Contracts\Events\V1\ClinicRegistered;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\Shared\Infrastructure\Messaging\InboxGuard;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Tenancy\InTenant;

/*
 * A new clinic starts with the Particular table and the default list of the
 * PRD-005 annex, without prices, editable like any other (RN-CAT-011,
 * CA-CAT-001, D-086), through clinics.clinic_registered.v1. Tests use the
 * sync queue, so the relay delivers at once.
 */

mutates(SeedDefaultCatalog::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-25 09:00:00', 'America/Sao_Paulo'));
    $this->catalog = static fn (Uuid $clinic): array => InTenant::run($clinic, static fn (): array => [
        'tables' => array_map(static fn (PriceTable $table): array => [$table->name()->value, $table->isParticular()], app(PriceTableRepository::class)->all()),
        'groups' => array_map(static fn ($group): string => $group->name()->value, app(ProcedureGroupRepository::class)->all()),
        'procedures' => app(ProcedureRepository::class)->search(new ProcedureFilter(withInactive: true)),
    ]);
});

test('RN-CAT-011: a registered clinic receives the Particular and the 12 groups and 124 procedures of the list, active, without code, with the TUSS of the annex (CA-CAT-001)', function (): void {
    expect(app(EventSubscriptions::class)->consumersOf(ClinicRegistered::name()))->toContain(SeedDefaultCatalog::class);

    $clinic = ClinicInput::register(ClinicInput::company());
    app(OutboxRelay::class)->relay(100);
    $catalog = ($this->catalog)($clinic);

    $expected = [];
    foreach (DefaultCatalog::groups() as $items) {
        foreach ($items as [$name, $tuss]) {
            $expected[$name] = $tuss;
        }
    }

    $found = [];
    foreach ($catalog['procedures'] as $procedure) {
        /** @var Procedure $procedure */
        expect($procedure->isActive())->toBeTrue()->and($procedure->code())->toBeNull();
        $found[$procedure->name()->value] = $procedure->tuss()?->value;
    }

    expect($catalog['tables'])->toBe([['Particular', true]])
        ->and($catalog['groups'])->toEqualCanonicalizing(array_keys(DefaultCatalog::groups()))
        ->and($catalog['groups'])->toHaveCount(12)
        ->and($found)->toHaveCount(124)
        ->and($found)->toEqualCanonicalizing($expected)
        ->and(array_filter($found))->toHaveCount(63);
});

test('RN-CAT-011: the list comes once, even when the event arrives again, and never over a catalog the clinic already has', function (): void {
    $clinic = Uuid::generate(app(Clock::class));
    $message = new IntegrationMessage(Uuid::generate(app(Clock::class)), ClinicRegistered::name(), $clinic, app(Clock::class)->now(), []);
    $deliver = static fn (IntegrationMessage $message) => InTenant::run($clinic, static fn () => app(InboxGuard::class)->handle(
        SeedDefaultCatalog::class,
        $message,
        static fn () => app(SeedDefaultCatalog::class)->handle($message),
    ));

    $deliver($message);
    $deliver($message);
    expect(($this->catalog)($clinic)['procedures'])->toHaveCount(124);

    $other = Uuid::generate(app(Clock::class));
    CatalogInput::particular($other);
    InTenant::run($other, static fn () => app(SeedDefaultCatalog::class)->handle(new IntegrationMessage(Uuid::generate(app(Clock::class)), ClinicRegistered::name(), $other, app(Clock::class)->now(), [])));

    expect(($this->catalog)($other))->toBe(['tables' => [['Particular', true]], 'groups' => [], 'procedures' => []]);
});

test('RN-CAT-011: every procedure of the list is a valid procedure, one per name, and every TUSS code only digits', function (): void {
    $keys = [];

    foreach (DefaultCatalog::groups() as $group => $items) {
        CatalogName::group($group);

        foreach ($items as [$name, $tuss]) {
            $keys[] = CatalogName::procedure($name)->key();
            TussCode::fromInput($tuss);
        }
    }

    expect($keys)->toHaveCount(124)->and(array_unique($keys))->toHaveCount(124);
});
