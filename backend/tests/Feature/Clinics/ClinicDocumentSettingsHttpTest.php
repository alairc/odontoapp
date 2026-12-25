<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Clinics\Application\Documents\ChangeDocumentPaperSize;
use OdontoApp\Clinics\Domain\Documents\DocumentSettingsRepository;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresDocumentSettingsRepository;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ChangeDocumentPaperSizeController;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * The paper of the clinic's documents (RN-PRO-045, D-085), in Dados da
 * clínica: A5 until the titular chooses A4. Today is Friday, 2026-12-25,
 * 10:00 in São Paulo. Maria Teles is the titular; Juliana Prado is a
 * collaborator.
 */

// GetClinicData, ClinicDataView and ClinicDataController are mutated by ClinicLogoHttpTest, which covers all their fields.
mutates(
    ChangeDocumentPaperSize::class,
    ChangeDocumentPaperSizeController::class,
    PostgresDocumentSettingsRepository::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-25 10:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria, 'juliana.prado@sorriso.example');
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->choose = fn (mixed $paper) => $this->putJson('/api/v1/clinic/document-settings', $paper === null ? [] : ['paper_size' => $paper]);
    $this->row = fn (Uuid $clinic): ?object => InTenant::run($clinic, fn (): ?object => DB::table('clinics.clinic_document_settings')->first());
});

test('RN-PRO-045: a clinic that never chose prints in A5, and Dados da clínica says so to everyone', function (): void {
    ($this->as)($this->juliana);

    $this->getJson('/api/v1/clinic')->assertOk()->assertJsonPath('data.document_settings', ['paper_size' => 'A5']);
    expect(($this->row)($this->clinic))->toBeNull();
});

test('RN-PRO-045: the titular chooses A4; everyone in the clinic sees it, and the change is audited', function (): void {
    ($this->as)($this->maria);

    ($this->choose)('A4')->assertOk()->assertExactJson(['data' => ['paper_size' => 'A4']]);

    $row = ($this->row)($this->clinic);
    $audit = InTenant::run($this->clinic, fn (): array => DB::table('shared.audit_log')->where('action', 'clinics.document_paper_size_changed')->get()->all());
    expect($row->paper_size)->toBe('A4')
        ->and($row->changed_by)->toBe($this->maria->value)
        ->and(new DateTimeImmutable($row->changed_at))->toEqual(new DateTimeImmutable('2026-12-25 10:00:00', new DateTimeZone('America/Sao_Paulo')))
        ->and($audit)->toHaveCount(1)
        ->and($audit[0]->subject_id)->toBe($this->clinic->value)
        ->and($audit[0]->actor_id)->toBe($this->maria->value)
        ->and(json_decode((string) $audit[0]->metadata, true))->toBe(['paper_size' => 'A4']);

    ($this->as)($this->juliana);
    $this->getJson('/api/v1/clinic')->assertJsonPath('data.document_settings.paper_size', 'A4');
});

test('RN-PRO-045: choosing again replaces the paper (one row per clinic); case and spaces do not matter', function (): void {
    ($this->as)($this->maria);
    ($this->choose)('A4')->assertOk();
    $this->clock->advance('PT1H');

    ($this->choose)(' a5 ')->assertOk()->assertJsonPath('data.paper_size', 'A5');

    $rows = InTenant::run($this->clinic, fn (): int => DB::table('clinics.clinic_document_settings')->count());
    expect($rows)->toBe(1)
        ->and(($this->row)($this->clinic)->paper_size)->toBe('A5')
        ->and(new DateTimeImmutable(($this->row)($this->clinic)->changed_at))->toEqual(new DateTimeImmutable('2026-12-25 11:00:00', new DateTimeZone('America/Sao_Paulo')));
    $this->getJson('/api/v1/clinic')->assertJsonPath('data.document_settings.paper_size', 'A5');
});

test('D-085: only the titular chooses the paper; a collaborator gets CLINIC_DATA_TITULAR_ONLY and nothing changes', function (): void {
    ($this->as)($this->juliana);

    ($this->choose)('A4')->assertForbidden()->assertJsonPath('code', 'CLINIC_DATA_TITULAR_ONLY');

    expect(($this->row)($this->clinic))->toBeNull();
});

test('D-085: a paper that is not A5 nor A4 is DOCUMENT_PAPER_SIZE_INVALID on paper_size; no paper is REQUIRED', function (mixed $paper, string $code): void {
    ($this->as)($this->maria);

    ($this->choose)($paper)->assertUnprocessable()
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('violations.0.field', 'paper_size')
        ->assertJsonPath('violations.0.code', $code);

    expect(($this->row)($this->clinic))->toBeNull();
})->with([
    'Letter' => ['Carta', 'DOCUMENT_PAPER_SIZE_INVALID'],
    'A3' => ['A3', 'DOCUMENT_PAPER_SIZE_INVALID'],
    'missing' => [null, 'REQUIRED'],
]);

test('RN-IAM-001: the paper of one clinic is not the paper of another', function (): void {
    ($this->as)($this->maria);
    ($this->choose)('A4')->assertOk();
    $other = IdentityInput::account(ClinicInput::cnpj(2), 'rafael.couto@outra.example');

    ($this->as)($other['user']);

    $this->getJson('/api/v1/clinic')->assertJsonPath('data.document_settings.paper_size', 'A5');
    expect(($this->row)($other['clinic']))->toBeNull()
        ->and(($this->row)($this->clinic)->paper_size)->toBe('A4');
});

test('RN-PRO-045: the use case reads the paper without case or spaces, whatever the transport trimmed before', function (): void {
    $actor = IdentityInput::actor($this->clinic, $this->maria);

    expect(InTenant::run($this->clinic, fn () => app(ChangeDocumentPaperSize::class)->handle($actor, " a4\t")))->toBe(PaperSize::A4)
        ->and(($this->row)($this->clinic)->paper_size)->toBe('A4');
});

test('RN-PRO-045: a new choice records who made it and when, replacing the previous author', function (): void {
    $repository = app(DocumentSettingsRepository::class);
    InTenant::run($this->clinic, fn () => $repository->changePaperSize($this->clinic, PaperSize::A4, $this->juliana, new DateTimeImmutable('2026-12-24 09:00:00')));

    InTenant::run($this->clinic, fn () => $repository->changePaperSize($this->clinic, PaperSize::A5, $this->maria, new DateTimeImmutable('2026-12-25 09:30:00')));

    $row = ($this->row)($this->clinic);
    expect($row->paper_size)->toBe('A5')
        ->and($row->changed_by)->toBe($this->maria->value)
        ->and(new DateTimeImmutable($row->changed_at))->toEqual(new DateTimeImmutable('2026-12-25 09:30:00'))
        ->and(InTenant::run($this->clinic, fn () => $repository->paperSizeOf($this->clinic)))->toBe(PaperSize::A5);
});
