<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuota;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuotas;
use OdontoApp\Clinics\Application\ClinicData\ClinicDataView;
use OdontoApp\Clinics\Application\ClinicData\GetClinicData;
use OdontoApp\Clinics\Application\Logo\ChangeClinicLogo;
use OdontoApp\Clinics\Application\Logo\ClinicLogoView;
use OdontoApp\Clinics\Application\Logo\DownloadClinicLogo;
use OdontoApp\Clinics\Application\Logo\IssueClinicLogoLink;
use OdontoApp\Clinics\Application\Logo\RemoveClinicLogo;
use OdontoApp\Clinics\Domain\Logo\ClinicLogo;
use OdontoApp\Clinics\Infrastructure\Persistence\PostgresClinicLogoRepository;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ChangeClinicLogoController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicDataController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicLogoContentController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicLogoLinkController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\RemoveClinicLogoController;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\Clinics\LogoInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Storage\InMemoryFileStorage;
use Tests\Support\Tenancy\InTenant;

/*
 * The clinic's logo (RN-PRO-044, D-075, D-082, ADR-0017 §5), sent by the
 * titular in Dados da clínica and stored in the Garage of the Compose. Today
 * is Thursday, 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular;
 * Juliana Prado is a collaborator.
 */

mutates(
    ClinicLogo::class,
    ChangeClinicLogo::class,
    RemoveClinicLogo::class,
    IssueClinicLogoLink::class,
    DownloadClinicLogo::class,
    ClinicLogoView::class,
    ClinicDataView::class,
    GetClinicData::class,
    PostgresClinicLogoRepository::class,
    ChangeClinicLogoController::class,
    RemoveClinicLogoController::class,
    ClinicLogoLinkController::class,
    ClinicLogoContentController::class,
    ClinicDataController::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->send = fn (mixed $file): TestResponse => $this->post('/api/v1/clinic/logo', $file === null ? [] : ['file' => $file], ['Accept' => 'application/json']);
    $this->key = fn (string $logoId): StorageKey => new StorageKey($this->clinic, ClinicLogo::STORAGE_AREA, new Uuid($logoId));
    $this->audit = fn (string $action): array => InTenant::run($this->clinic, fn (): array => DB::table('shared.audit_log')->where('action', $action)->get()->all());
    $this->rows = fn (): int => InTenant::run($this->clinic, fn (): int => DB::table('clinics.clinic_logos')->count());
});

test('RN-PRO-044: the titular sends a PNG logo; Dados da clínica shows it to everyone and the object is stored', function (): void {
    ($this->as)($this->maria);

    $logo = ($this->send)(LogoInput::upload())
        ->assertOk()
        ->assertJsonPath('data.type', 'png')
        ->assertJsonPath('data.media_type', 'image/png')
        ->assertJsonPath('data.size_bytes', strlen(ExamFileInput::png()))
        ->assertJsonPath('data.uploaded_at', '2026-12-24T09:00:00-03:00')
        ->json('data');

    expect(app(FileStorage::class)->exists(($this->key)($logo['id'])))->toBeTrue()
        ->and(($this->audit)('clinics.logo_changed'))->toHaveCount(1)
        ->and(json_decode((string) ($this->audit)('clinics.logo_changed')[0]->metadata, true))->toBe(['type' => 'png', 'size_bytes' => strlen(ExamFileInput::png())]);

    ($this->as)($this->juliana);
    $this->getJson('/api/v1/clinic')->assertOk()->assertJsonPath('data.logo', $logo);
});

test('RN-PRO-044: a clinic without a logo shows none', function (): void {
    ($this->as)($this->juliana);

    $this->getJson('/api/v1/clinic')->assertOk()->assertJsonPath('data.logo', null);
    $this->getJson('/api/v1/clinic/logo/link')->assertNotFound()->assertJsonPath('code', 'CLINIC_LOGO_NOT_FOUND');
});

test('D-082: a new logo replaces the current one, and the old object is deleted', function (): void {
    ($this->as)($this->maria);
    $old = LogoInput::stored($this->clinic, $this->juliana);
    $this->clock->advance('PT1H');

    $new = ($this->send)(LogoInput::upload(ExamFileInput::jpeg(), 'logo.jpg'))->assertOk()->assertJsonPath('data.type', 'jpeg')->json('data.id');
    $row = InTenant::run($this->clinic, fn (): object => DB::table('clinics.clinic_logos')->first());

    expect(app(FileStorage::class)->exists($old->storageKey()))->toBeFalse()
        ->and(app(FileStorage::class)->exists(($this->key)($new)))->toBeTrue()
        ->and(($this->rows)())->toBe(1)
        ->and($row->logo_id)->toBe($new)
        ->and($row->type)->toBe('jpeg')
        ->and($row->size_bytes)->toBe(strlen(ExamFileInput::jpeg()))
        ->and($row->uploaded_by)->toBe($this->maria->value)
        ->and(new DateTimeImmutable($row->uploaded_at))->toEqual(new DateTimeImmutable('2026-12-24 10:00:00', new DateTimeZone('America/Sao_Paulo')));

    $this->getJson('/api/v1/clinic')->assertJsonPath('data.logo.id', $new)->assertJsonPath('data.logo.media_type', 'image/jpeg');
});

test('D-082: removing the logo deletes the row and the object; removing again finds nothing', function (): void {
    ($this->as)($this->maria);
    $logo = LogoInput::stored($this->clinic, $this->maria);

    $this->deleteJson('/api/v1/clinic/logo')->assertNoContent();

    expect(app(FileStorage::class)->exists($logo->storageKey()))->toBeFalse()
        ->and(($this->rows)())->toBe(0)
        ->and(($this->audit)('clinics.logo_removed'))->toHaveCount(1);
    $this->getJson('/api/v1/clinic')->assertJsonPath('data.logo', null);

    $this->deleteJson('/api/v1/clinic/logo')->assertNotFound()->assertJsonPath('code', 'CLINIC_LOGO_NOT_FOUND');
});

test('D-082: only the titular sends or removes the logo, whatever the permissions of the others', function (): void {
    $storage = new InMemoryFileStorage;
    $this->app->instance(FileStorage::class, $storage);
    $logo = LogoInput::stored($this->clinic, $this->maria);
    ($this->as)($this->juliana);

    ($this->send)(LogoInput::upload())->assertForbidden()->assertJsonPath('code', 'CLINIC_DATA_TITULAR_ONLY');
    $this->deleteJson('/api/v1/clinic/logo')->assertForbidden()->assertJsonPath('code', 'CLINIC_DATA_TITULAR_ONLY');

    expect($storage->puts)->toBe(1)
        ->and($storage->exists($logo->storageKey()))->toBeTrue()
        ->and(($this->rows)())->toBe(1);
});

test('D-082: the logo is PNG or JPEG up to 2 MB, told by the content', function (?Closure $file, string $code): void {
    $storage = new InMemoryFileStorage;
    $this->app->instance(FileStorage::class, $storage);
    ($this->as)($this->maria);

    ($this->send)($file === null ? null : $file())
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('violations.0.field', 'file')
        ->assertJsonPath('violations.0.code', $code);

    expect($storage->puts)->toBe(0)->and(($this->rows)())->toBe(0);
})->with([
    'no file' => [null, 'CLINIC_LOGO_REQUIRED'],
    'empty' => [fn () => LogoInput::upload(''), 'CLINIC_LOGO_EMPTY'],
    'over 2 MB' => [fn () => LogoInput::upload(ExamFileInput::png().str_repeat("\x00", ClinicLogo::MAX_BYTES)), 'CLINIC_LOGO_TOO_LARGE'],
    'a PDF named .png' => [fn () => LogoInput::upload(ExamFileInput::pdf()), 'CLINIC_LOGO_TYPE_NOT_ALLOWED'],
    'a HEIC' => [fn () => LogoInput::upload(ExamFileInput::heic(), 'logo.heic'), 'CLINIC_LOGO_TYPE_NOT_ALLOWED'],
]);

test('D-082: a logo of exactly 2 MB is accepted', function (): void {
    ($this->as)($this->maria);
    $bytes = ExamFileInput::png().str_repeat("\x00", ClinicLogo::MAX_BYTES - strlen(ExamFileInput::png()));

    ($this->send)(LogoInput::upload($bytes))->assertOk()->assertJsonPath('data.size_bytes', ClinicLogo::MAX_BYTES);
});

test('D-082: the logo is outside the quota of the exams', function (): void {
    $this->app->instance(ExamStorageQuotas::class, new class implements ExamStorageQuotas
    {
        public function current(): ExamStorageQuota
        {
            return new ExamStorageQuota(1);
        }
    });
    ($this->as)($this->maria);

    ($this->send)(LogoInput::upload())->assertOk();

    expect(InTenant::run($this->clinic, fn (): int => DB::table('clinical.exam_storage_usage')->count()))->toBe(0);
    $this->getJson('/api/v1/exam-storage')->assertOk()->assertJsonPath('data.used_bytes', 0);
});

test('D-082: if recording fails, the new object is deleted and the current logo stays', function (): void {
    $storage = new InMemoryFileStorage;
    $this->app->instance(FileStorage::class, $storage);
    $old = LogoInput::stored($this->clinic, $this->maria);
    $this->app->instance(AuditTrail::class, new class implements AuditTrail
    {
        public function record(AuditEntry $entry): void
        {
            throw new RuntimeException('audit down');
        }
    });
    ($this->as)($this->maria);
    $this->withoutExceptionHandling();

    expect(fn () => ($this->send)(LogoInput::upload()))->toThrow(RuntimeException::class, 'audit down')
        ->and($storage->puts)->toBe(2)
        ->and(array_keys($storage->objects))->toBe([(string) $old->storageKey()])
        ->and(InTenant::run($this->clinic, fn (): ?string => DB::table('clinics.clinic_logos')->value('logo_id')))->toBe($old->id->value);
});

test('T-211: when the old object cannot be deleted, the change still holds and the orphan stays', function (): void {
    $storage = new InMemoryFileStorage;
    $this->app->instance(FileStorage::class, $storage);
    $old = LogoInput::stored($this->clinic, $this->maria);
    $storage->failDeletes = true;
    ($this->as)($this->maria);

    $new = ($this->send)(LogoInput::upload())->assertOk()->json('data.id');
    $this->getJson('/api/v1/clinic')->assertJsonPath('data.logo.id', $new);

    $this->deleteJson('/api/v1/clinic/logo')->assertNoContent();

    expect($storage->exists($old->storageKey()))->toBeTrue()
        ->and($storage->exists(($this->key)($new)))->toBeTrue()
        ->and(($this->rows)())->toBe(0);
});

test('RN-PRO-044: everyone in the clinic opens the logo by a 5-minute link; the image streams inline and is never cached', function (): void {
    $logo = LogoInput::stored($this->clinic, $this->maria);
    ($this->as)($this->juliana);

    $link = $this->getJson('/api/v1/clinic/logo/link')
        ->assertOk()
        ->assertJsonPath('data.expires_at', '2026-12-24T09:05:00-03:00')
        ->json('data.url');

    expect($link)->toStartWith("/api/v1/clinic/logo/{$logo->id->value}/content?expires=");

    $response = $this->get($link)->assertOk();

    expect($response->streamedContent())->toBe(ExamFileInput::png())
        ->and($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('Content-Length'))->toBe((string) strlen(ExamFileInput::png()))
        ->and($response->headers->get('Content-Disposition'))->toBe('inline')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

test('CA-PRO-003: a logo link altered or expired answers 403', function (): void {
    $logo = LogoInput::stored($this->clinic, $this->maria);
    ($this->as)($this->juliana);
    $query = LogoInput::link($logo->id);
    $url = "/api/v1/clinic/logo/{$logo->id->value}/content";

    $this->getJson($url.'?'.http_build_query([...$query, 'signature' => str_repeat('0', 64)]))
        ->assertForbidden()
        ->assertJsonPath('code', 'CLINIC_LOGO_LINK_INVALID')
        ->assertJsonPath('detail', 'O link do logotipo expirou ou não é válido. Abra a página de novo.');
    $this->getJson($url)->assertForbidden()->assertJsonPath('code', 'CLINIC_LOGO_LINK_INVALID');

    $this->clock->advance('PT301S');
    $this->getJson($url.'?'.http_build_query($query))->assertForbidden()->assertJsonPath('code', 'CLINIC_LOGO_LINK_INVALID');
});

test('D-082: a link to a replaced logo finds nothing', function (): void {
    $old = LogoInput::stored($this->clinic, $this->maria);
    LogoInput::stored($this->clinic, $this->maria);
    ($this->as)($this->juliana);

    $this->getJson("/api/v1/clinic/logo/{$old->id->value}/content?".http_build_query(LogoInput::link($old->id)))
        ->assertNotFound()
        ->assertJsonPath('code', 'CLINIC_LOGO_NOT_FOUND');
});

test('RN-PRO-044: logged out, the logo routes answer 401', function (): void {
    $logo = LogoInput::stored($this->clinic, $this->maria);

    ($this->send)(LogoInput::upload())->assertUnauthorized();
    $this->deleteJson('/api/v1/clinic/logo')->assertUnauthorized();
    $this->getJson('/api/v1/clinic/logo/link')->assertUnauthorized();
    $this->getJson("/api/v1/clinic/logo/{$logo->id->value}/content?".http_build_query(LogoInput::link($logo->id)))->assertUnauthorized();
});

test('RN-PRO-044: a storage outage while sending answers 503 and records nothing', function (): void {
    $storage = new InMemoryFileStorage;
    $storage->failPuts = true;
    $this->app->instance(FileStorage::class, $storage);
    ($this->as)($this->maria);

    ($this->send)(LogoInput::upload())->assertStatus(503)->assertJsonPath('code', 'FILE_STORAGE_UNAVAILABLE');

    expect(($this->rows)())->toBe(0);
});
