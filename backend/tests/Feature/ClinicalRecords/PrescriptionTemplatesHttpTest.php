<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ChangePrescriptionTemplate;
use OdontoApp\ClinicalRecords\Application\Prescriptions\CreatePrescriptionTemplate;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ListPrescriptionTemplates;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionTemplateRules;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionTemplateView;
use OdontoApp\ClinicalRecords\Application\Prescriptions\RemovePrescriptionTemplate;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresPrescriptionTemplateRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\PrescriptionTemplateStore;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Prescription templates of the clinic (RN-PRO-040, D-085, T-233). Maria
 * Teles is the titular; Rafael Couto is a Professional who will lose
 * catalog.manage. The medicines are fictional examples.
 */

mutates(
    ListPrescriptionTemplates::class,
    CreatePrescriptionTemplate::class,
    ChangePrescriptionTemplate::class,
    RemovePrescriptionTemplate::class,
    PrescriptionTemplateRules::class,
    PrescriptionTemplateView::class,
    PrescriptionTemplate::class,
    PrescriptionText::class,
    PostgresPrescriptionTemplateRepository::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->create = fn (array $body): TestResponse => $this->postJson('/api/v1/prescription-templates', $body);
    $this->list = fn (): array => $this->getJson('/api/v1/prescription-templates')->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->get());
});

test('RN-PRO-040: whoever has catalog.manage creates a template; one-line fields collapse spaces, the posology keeps its lines', function (): void {
    $response = ($this->create)([
        'name' => '  Amoxicilina   500 mg ',
        'use' => 'internal',
        'concentration' => ' 500  mg ',
        'presentation' => "Cápsula\tgelatinosa",
        'posology' => "  Tomar 1 cápsula de 8 em 8 horas.\r\nPor 7 dias.  ",
        'description' => 'Não interromper antes do fim.',
    ])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'name' => 'Amoxicilina 500 mg',
        'use' => 'internal',
        'concentration' => '500 mg',
        'presentation' => 'Cápsula gelatinosa',
        'posology' => "Tomar 1 cápsula de 8 em 8 horas.\nPor 7 dias.",
        'description' => 'Não interromper antes do fim.',
        'version' => 1,
    ]);
    expect(($this->list)())->toBe([$response->json('data')]);

    $audit = ($this->audits)('clinical.prescription_template_created')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->subject_type)->toBe('clinical.prescription_template')
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['name' => 'Amoxicilina 500 mg', 'use' => 'internal']);
});

test('RN-PRO-040: only the name and the use are required; blank optional fields are stored as null', function (): void {
    $response = ($this->create)(['name' => 'Bochecho', 'use' => 'external', 'concentration' => '  ', 'presentation' => '', 'posology' => " \n ", 'description' => null])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'use' => 'external',
        'concentration' => null,
        'presentation' => null,
        'posology' => null,
        'description' => null,
    ]);
});

test('RN-PRO-040: the list has every template by name, accents and case ignored, for any member of the clinic', function (): void {
    ($this->create)(['name' => 'Paracetamol', 'use' => 'internal'])->assertCreated();
    ($this->create)(['name' => 'ácido mefenâmico', 'use' => 'internal'])->assertCreated();
    ($this->create)(['name' => 'Bochecho com clorexidina', 'use' => 'external'])->assertCreated();
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($this->rafael);

    expect(array_column(($this->list)(), 'name'))->toBe(['ácido mefenâmico', 'Bochecho com clorexidina', 'Paracetamol']);
});

test('RN-PRO-040: every broken field is reported at once', function (): void {
    $response = ($this->create)([
        'name' => 'Ab',
        'use' => 'oral',
        'concentration' => str_repeat('a', 251),
        'presentation' => str_repeat('b', 251),
        'posology' => str_repeat('c', 1001),
        'description' => str_repeat('d', 1001),
    ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(($this->codes)($response))->toBe([
        ['PRESCRIPTION_TEXT_TOO_SHORT', 'name'],
        ['PRESCRIPTION_USE_INVALID', 'use'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'concentration'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'presentation'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'posology'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'description'],
    ])->and($response->json('violations.2.message'))->toBe('O texto pode ter no máximo 250 caracteres.')
        ->and($response->json('violations.4.message'))->toBe('O texto pode ter no máximo 1.000 caracteres.')
        ->and(($this->list)())->toBe([]);
});

test('RN-PRO-040: a missing name and use are reported, and the limits themselves are accepted', function (): void {
    $missing = ($this->create)([])->assertUnprocessable();
    expect(($this->codes)($missing))->toBe([['PRESCRIPTION_TEXT_REQUIRED', 'name'], ['PRESCRIPTION_USE_INVALID', 'use']])
        ->and($missing->json('violations.0.message'))->toBe('Informe o nome.');

    expect(($this->codes)(($this->create)(['name' => str_repeat('n', 151), 'use' => 'INTERNAL'])->assertUnprocessable()))
        ->toBe([['PRESCRIPTION_TEXT_TOO_LONG', 'name'], ['PRESCRIPTION_USE_INVALID', 'use']]);

    ($this->create)([
        'name' => str_repeat('n', 150),
        'use' => 'internal',
        'concentration' => str_repeat('a', 250),
        'presentation' => str_repeat('b', 250),
        'posology' => str_repeat('c', 1000),
        'description' => str_repeat('d', 1000),
    ])->assertCreated();
    ($this->create)(['name' => 'Gelo.', 'use' => 'external'])->assertCreated();

    expect(($this->list)())->toHaveCount(2);
});

test('RN-PRO-040: two templates of the clinic may not share a name, accents and case ignored; another clinic may', function (): void {
    ($this->create)(['name' => 'Dipirona sódica', 'use' => 'internal'])->assertCreated();

    expect(($this->codes)(($this->create)(['name' => 'DIPIRONA  SODICA', 'use' => 'internal'])->assertUnprocessable()))
        ->toBe([['PRESCRIPTION_TEMPLATE_DUPLICATED', 'name']]);

    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');
    ($this->as)($other['user']);
    ($this->create)(['name' => 'Dipirona sódica', 'use' => 'internal'])->assertCreated();
});

test('RN-PRO-040: a change replaces every field, keeps its own name free, and is audited', function (): void {
    $template = ($this->create)(['name' => 'Ibuprofeno', 'use' => 'internal', 'concentration' => '600 mg', 'posology' => '1 comprimido de 8 em 8 horas.'])->json('data');
    ($this->create)(['name' => 'Nimesulida', 'use' => 'internal'])->assertCreated();

    $response = $this->putJson("/api/v1/prescription-templates/{$template['id']}", [
        'version' => 1,
        'name' => 'IBUPROFENO',
        'use' => 'external',
        'presentation' => 'Gel',
    ])->assertOk();

    expect($response->json('data'))->toBe([
        'id' => $template['id'],
        'name' => 'IBUPROFENO',
        'use' => 'external',
        'concentration' => null,
        'presentation' => 'Gel',
        'posology' => null,
        'description' => null,
        'as_item' => ['medication' => 'IBUPROFENO', 'concentration' => null, 'presentation' => 'Gel', 'posology' => null, 'use' => 'external'],
        'version' => 2,
    ])->and(($this->list)()[0])->toBe($response->json('data'));

    $audit = ($this->audits)('clinical.prescription_template_changed')->sole();
    expect($audit->subject_id)->toBe($template['id'])
        ->and($audit->subject_type)->toBe('clinical.prescription_template')
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['name' => 'IBUPROFENO', 'use' => 'external']);

    expect(($this->codes)($this->putJson("/api/v1/prescription-templates/{$template['id']}", ['version' => 2, 'name' => 'nimesulida', 'use' => 'x'])->assertUnprocessable()))
        ->toBe([['PRESCRIPTION_TEMPLATE_DUPLICATED', 'name'], ['PRESCRIPTION_USE_INVALID', 'use']]);
    $this->putJson("/api/v1/prescription-templates/{$template['id']}", ['version' => 1, 'name' => 'Ibuprofeno', 'use' => 'internal'])
        ->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');
});

test('RN-PRO-040: a template is removed for good, with the version seen, and the removal is audited', function (): void {
    $id = ($this->create)(['name' => 'Cetoprofeno', 'use' => 'internal'])->json('data.id');
    $kept = ($this->create)(['name' => 'Paracetamol', 'use' => 'internal'])->json('data');

    $this->deleteJson("/api/v1/prescription-templates/{$id}", ['version' => 2])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->deleteJson("/api/v1/prescription-templates/{$id}", ['version' => 1])->assertNoContent();
    $this->deleteJson("/api/v1/prescription-templates/{$id}", ['version' => 1])->assertNotFound()
        ->assertJsonPath('code', 'PRESCRIPTION_TEMPLATE_NOT_FOUND')->assertJsonPath('detail', 'Modelo de receita não encontrado.');
    $this->putJson("/api/v1/prescription-templates/{$id}", ['version' => 1, 'name' => 'Cetoprofeno', 'use' => 'internal'])->assertNotFound();

    $audit = ($this->audits)('clinical.prescription_template_removed')->sole();
    expect(($this->list)())->toBe([$kept])
        ->and(InTenant::run($this->clinic, static fn () => DB::table('clinical.prescription_templates')->where('template_id', $id)->count()))->toBe(0)
        ->and($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode((string) $audit->metadata, true))->toBe(['name' => 'Cetoprofeno']);
});

test('RN-PRO-040: without catalog.manage nothing changes, and the refusal names the key', function (): void {
    $id = PrescriptionTemplateStore::stored($this->clinic);
    $this->putJson("/api/v1/users/{$this->rafael->value}/permissions", ['permissions' => ['clinical.view', 'clinical.write']])->assertNoContent();
    ($this->as)($this->rafael);

    ($this->create)(['name' => 'Paracetamol', 'use' => 'internal'])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'catalog.manage');
    $this->putJson("/api/v1/prescription-templates/{$id->value}", ['version' => 1, 'name' => 'Paracetamol', 'use' => 'internal'])
        ->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'catalog.manage');
    $this->deleteJson("/api/v1/prescription-templates/{$id->value}", ['version' => 1])
        ->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'catalog.manage');

    expect(array_column(($this->list)(), 'name'))->toBe(['Amoxicilina']);
});

test('RN-PRO-040: a name taken by another write after the check is refused as a duplicate, not as a server error', function (): void {
    $repository = app(PostgresPrescriptionTemplateRepository::class);
    $clock = app(Clock::class);
    $template = fn (string $name): PrescriptionTemplate => PrescriptionTemplate::create(Uuid::generate($clock), $this->clinic, PrescriptionText::name($name), PrescriptionUse::Internal, null, null, null, null);

    $error = InTenant::run($this->clinic, function () use ($repository, $template): ?DomainException {
        $repository->save($template('Clorexidina'));

        try {
            $repository->save($template('CLOREXIDINA'));
        } catch (DomainException $error) {
            return $error;
        }

        return null;
    });

    expect($error?->errorCode)->toBe('VALIDATION_FAILED')
        ->and($error?->getMessage())->toBe('Há dados inválidos. Corrija os campos indicados.')
        ->and(array_map(static fn ($v): array => [$v->code, $v->field, $v->message], $error?->violations ?? []))
        ->toBe([['PRESCRIPTION_TEMPLATE_DUPLICATED', 'name', 'Já existe um modelo de receita com este nome.']]);
});

test('RN-PRO-040: a write that lost the race to another one is refused, both on save and on removal', function (): void {
    $id = PrescriptionTemplateStore::stored($this->clinic);
    $repository = app(PostgresPrescriptionTemplateRepository::class);

    $codes = InTenant::run($this->clinic, function () use ($repository, $id): array {
        $first = $repository->get($id);
        $stale = $repository->get($id);
        $first->change(1, PrescriptionText::name('Amoxicilina'), PrescriptionUse::External, null, null, null, null);
        $repository->save($first);
        $codes = [];

        foreach ([static fn () => $repository->save($stale), static fn () => $repository->remove($stale)] as $write) {
            try {
                $write();
            } catch (DomainException $error) {
                $codes[] = $error->errorCode;
            }
        }

        return $codes;
    });

    expect($codes)->toBe(['VERSION_CONFLICT', 'VERSION_CONFLICT'])
        ->and(($this->list)()[0])->toMatchArray(['use' => 'external', 'concentration' => null, 'version' => 2]);
});

test('RN-PRO-040: a template of another clinic is not found', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');
    $id = PrescriptionTemplateStore::stored($other['clinic']);

    $this->putJson("/api/v1/prescription-templates/{$id->value}", ['version' => 1, 'name' => 'Paracetamol', 'use' => 'internal'])->assertNotFound();
    $this->deleteJson("/api/v1/prescription-templates/{$id->value}", ['version' => 1])->assertNotFound();

    expect(($this->list)())->toBe([]);
});
