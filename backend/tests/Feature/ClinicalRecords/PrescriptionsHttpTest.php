<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Documents\IssuedDataReader;
use OdontoApp\ClinicalRecords\Application\Prescriptions\AnnulPrescription;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ChangePrescription;
use OdontoApp\ClinicalRecords\Application\Prescriptions\DraftPrescription;
use OdontoApp\ClinicalRecords\Application\Prescriptions\IssuePrescription;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ListPrescriptions;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionsDesk;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionTemplateView;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionView;
use OdontoApp\ClinicalRecords\Application\Prescriptions\RemovePrescription;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ShowPrescription;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresPrescriptionRepository;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\PrescriptionRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\CertificateInput;
use Tests\Support\ClinicalRecords\StoredPrescription;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Prescriptions (RN-PRO-041, RN-PRO-042, RN-PRO-046, RN-PRO-049, D-085).
 * Today is Thursday, 2026-12-24, 09:00 in São Paulo. Maria Teles is the
 * titular and a Professional; Rui Almeida is a Professional; Joana Lima is at
 * the reception.
 */

mutates(
    DraftPrescription::class,
    ChangePrescription::class,
    RemovePrescription::class,
    IssuePrescription::class,
    AnnulPrescription::class,
    ListPrescriptions::class,
    ShowPrescription::class,
    PrescriptionsDesk::class,
    PrescriptionView::class,
    PrescriptionTemplateView::class,
    PrescriptionRequest::class,
    PostgresPrescriptionRepository::class,
    IssuedDataReader::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->item = static fn (array $overrides = []): array => [...StoredPrescription::ITEM, ...$overrides];
    $this->draft = function (array $body = [], ?Uuid $patient = null): TestResponse {
        $response = $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/prescriptions', ['items' => [($this->item)()], ...$body]);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->change = function (string $id, array $body): TestResponse {
        $response = $this->putJson("/api/v1/prescriptions/{$id}", ['items' => [($this->item)()], ...$body]);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->list = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/prescriptions")->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->permissions = fn (Uuid $user, array $keys) => $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
});

test('RN-PRO-042: a Professional drafts a prescription for themself by default, with items of both uses and the guidance; it is audited without content', function (): void {
    $response = ($this->draft)([
        'items' => [
            ($this->item)(['medication' => '  Ibuprofeno   600 mg ', 'concentration' => '600 mg', 'presentation' => 'Comprimido', 'posology' => "Tomar 1 comprimido a cada 8 horas.\r\nApós as refeições.", 'use' => 'internal']),
            ['medication' => 'Clorexidina 0,12%', 'concentration' => ' ', 'presentation' => null, 'posology' => 'Bochechar 15 ml por 1 minuto.', 'use' => 'external'],
        ],
        'guidance' => "  Evitar alimentos quentes.\r\nRetornar em 7 dias.  ",
    ])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'patient_id' => $this->mariana->value,
        'status' => 'draft',
        'professional_id' => $this->maria->value,
        'professional_name' => 'Maria Teles',
        'items' => [
            ['medication' => 'Ibuprofeno 600 mg', 'concentration' => '600 mg', 'presentation' => 'Comprimido', 'posology' => "Tomar 1 comprimido a cada 8 horas.\nApós as refeições.", 'use' => 'internal'],
            ['medication' => 'Clorexidina 0,12%', 'concentration' => null, 'presentation' => null, 'posology' => 'Bochechar 15 ml por 1 minuto.', 'use' => 'external'],
        ],
        'guidance' => "Evitar alimentos quentes.\nRetornar em 7 dias.",
        'created_by' => $this->maria->value,
        'created_by_name' => 'Maria Teles',
        'created_at' => '2026-12-24T09:00:00-03:00',
        'updated_at' => '2026-12-24T09:00:00-03:00',
        'issued' => null,
        'annulled' => null,
        'may_edit' => true,
        'may_issue' => true,
        'may_annul' => false,
        'version' => 1,
    ]);

    $audit = ($this->audits)('clinical.prescription_drafted')->sole();
    expect($audit->subject_type)->toBe('clinical.prescription')
        ->and($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'professional_id' => $this->maria->value])
        ->and($audit->metadata)->not->toContain('Ibuprofeno');
});

test('RN-PRO-042: a template gives the item to copy: its name as the medicine and its description below the posology (D-085)', function (): void {
    $template = $this->postJson('/api/v1/prescription-templates', [
        'name' => 'Amoxicilina 500 mg',
        'use' => 'internal',
        'concentration' => '500 mg',
        'presentation' => 'Cápsula',
        'posology' => 'Tomar 1 cápsula de 8 em 8 horas.',
        'description' => 'Não interromper antes do fim.',
    ])->assertCreated()->json('data');

    expect($template['as_item'])->toBe([
        'medication' => 'Amoxicilina 500 mg',
        'concentration' => '500 mg',
        'presentation' => 'Cápsula',
        'posology' => "Tomar 1 cápsula de 8 em 8 horas.\nNão interromper antes do fim.",
        'use' => 'internal',
    ])
        ->and($this->getJson('/api/v1/prescription-templates')->json('data.0.as_item'))->toBe($template['as_item']);

    $id = ($this->draft)(['items' => [[...$template['as_item'], 'posology' => $template['as_item']['posology'].' Tomar com água.']]])->assertCreated()->json('data.id');

    $this->putJson("/api/v1/prescription-templates/{$template['id']}", ['version' => 1, 'name' => 'Amoxicilina 875 mg', 'use' => 'internal'])->assertOk();
    $this->deleteJson("/api/v1/prescription-templates/{$template['id']}", ['version' => 2])->assertNoContent();

    expect($this->getJson("/api/v1/prescriptions/{$id}")->json('data.items.0'))->toMatchArray([
        'medication' => 'Amoxicilina 500 mg',
        'posology' => "Tomar 1 cápsula de 8 em 8 horas.\nNão interromper antes do fim. Tomar com água.",
    ]);
});

test('RN-PRO-042: every broken field is answered at once, each item\'s fields under its own number', function (): void {
    $response = ($this->draft)([
        'professional_id' => $this->joana->value,
        'items' => [
            ['medication' => ' ', 'use' => 'oral'],
            ($this->item)(),
            ['medication' => str_repeat('m', 151), 'concentration' => str_repeat('c', 251), 'presentation' => str_repeat('p', 251), 'posology' => str_repeat('x', 1001), 'use' => 'external'],
        ],
        'guidance' => str_repeat('g', 2001),
    ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(($this->codes)($response))->toBe([
        ['PRESCRIPTION_PROFESSIONAL_INVALID', 'professional_id'],
        ['PRESCRIPTION_TEXT_REQUIRED', 'items.0.medication'],
        ['PRESCRIPTION_USE_INVALID', 'items.0.use'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'items.2.medication'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'items.2.concentration'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'items.2.presentation'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'items.2.posology'],
        ['PRESCRIPTION_TEXT_TOO_LONG', 'guidance'],
    ]);

    expect(($this->codes)(($this->draft)(['items' => [], 'guidance' => str_repeat('g', 2001)])->assertUnprocessable()))->toBe([['PRESCRIPTION_ITEMS_REQUIRED', 'items'], ['PRESCRIPTION_TEXT_TOO_LONG', 'guidance']])
        ->and(($this->codes)(($this->draft)(['items' => []])->assertUnprocessable()))->toBe([['PRESCRIPTION_ITEMS_REQUIRED', 'items']])
        ->and(($this->codes)(($this->draft)(['items' => null])->assertUnprocessable()))->toBe([['PRESCRIPTION_ITEMS_REQUIRED', 'items']])
        ->and(($this->codes)(($this->draft)(['items' => array_fill(0, 31, ($this->item)())])->assertUnprocessable()))->toBe([['PRESCRIPTION_ITEMS_LIMIT', 'items']])
        ->and(($this->codes)(($this->draft)(['items' => [['use' => 'internal']]])->assertUnprocessable()))->toBe([['PRESCRIPTION_TEXT_REQUIRED', 'items.0.medication']])
        ->and(($this->codes)(($this->draft)(['items' => [['medication' => 'AAS']]])->assertUnprocessable()))->toBe([['PRESCRIPTION_USE_INVALID', 'items.0.use']]);

    $limits = ($this->draft)(['items' => array_fill(0, 30, ['medication' => str_repeat('m', 150), 'concentration' => str_repeat('c', 250), 'presentation' => str_repeat('p', 250), 'posology' => str_repeat('x', 1000), 'use' => 'internal']), 'guidance' => str_repeat('g', 2000)])->assertCreated();
    expect($limits->json('data.items'))->toHaveCount(30)
        ->and(($this->draft)(['items' => [['medication' => 'AAS', 'use' => 'internal']], 'guidance' => '  '])->assertCreated()->json('data'))->toMatchArray([
            'items' => [['medication' => 'AAS', 'concentration' => null, 'presentation' => null, 'posology' => null, 'use' => 'internal']],
            'guidance' => null,
        ]);
});

test('RN-PRO-046: the reception, with clinical.documents, drafts for a Professional it chooses; it may not issue it', function (): void {
    ($this->permissions)($this->joana, ['clinical.view', 'clinical.documents']);
    ($this->as)($this->joana);

    expect(($this->codes)(($this->draft)()->assertUnprocessable()))->toBe([['PRESCRIPTION_PROFESSIONAL_REQUIRED', 'professional_id']])
        ->and(($this->codes)(($this->draft)(['professional_id' => ''])->assertUnprocessable()))->toBe([['PRESCRIPTION_PROFESSIONAL_REQUIRED', 'professional_id']])
        ->and(($this->codes)(($this->draft)(['professional_id' => 'nao-e-id'])->assertUnprocessable()))->toBe([['UUID_INVALID', 'professional_id']]);

    $data = ($this->draft)(['professional_id' => $this->rui->value])->assertCreated()->json('data');

    expect($data)->toMatchArray(['professional_id' => $this->rui->value, 'professional_name' => 'Rui Almeida', 'created_by' => $this->joana->value, 'created_by_name' => 'Joana Lima', 'may_edit' => true, 'may_issue' => false]);
    $this->postJson("/api/v1/prescriptions/{$data['id']}/issue", ['version' => 1])->assertForbidden()->assertJsonPath('code', 'PRESCRIPTION_ISSUE_NOT_ALLOWED');
});

test('RN-PRO-046: any user with clinical.documents changes a draft; the version guards against a change made first; it is audited', function (): void {
    $id = ($this->draft)()->json('data.id');
    ($this->permissions)($this->joana, ['clinical.view', 'clinical.documents']);
    ($this->as)($this->joana);

    $data = ($this->change)($id, ['version' => 1, 'professional_id' => $this->rui->value, 'items' => [($this->item)(['medication' => 'Paracetamol 750 mg'])], 'guidance' => 'Repouso.'])->assertOk()->json('data');

    expect($data)->toMatchArray([
        'professional_id' => $this->rui->value,
        'guidance' => 'Repouso.',
        'created_by' => $this->maria->value,
        'updated_at' => '2026-12-24T09:01:00-03:00',
        'version' => 2,
    ])->and(array_column($data['items'], 'medication'))->toBe(['Paracetamol 750 mg']);
    ($this->change)($id, ['version' => 1, 'professional_id' => $this->rui->value, 'items' => []])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    expect(($this->codes)(($this->change)($id, ['version' => 2, 'professional_id' => $this->rui->value, 'items' => []])->assertUnprocessable()))->toBe([['PRESCRIPTION_ITEMS_REQUIRED', 'items']]);

    $audit = ($this->audits)('clinical.prescription_changed')->sole();
    expect($audit->actor_id)->toBe($this->joana->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'professional_id' => $this->rui->value]);
});

test('RN-PRO-049: the Professional issues the draft, which keeps the patient, the CRO/UF, the clinic and the day as they were; it is audited', function (): void {
    $id = ($this->draft)()->json('data.id');

    $data = $this->postJson("/api/v1/prescriptions/{$id}/issue", ['version' => 1])->assertOk()->json('data');

    $printed = [
        'at' => '2026-12-24T09:01:00-03:00',
        'patient_name' => 'Mariana Lopes',
        'professional_name' => 'Maria Teles',
        'license_number' => '12345',
        'license_state' => 'SP',
        'clinic_name' => 'Clínica Sorriso',
        'clinic_address' => 'Avenida Central, 2000 - Jardim Exemplo - São Paulo/SP - CEP 01310-100',
        'clinic_city' => 'São Paulo',
        'clinic_state' => 'SP',
        'clinic_phone' => '(11) 3456-7890',
        'document_date' => '2026-12-24',
    ];
    expect($data)->toMatchArray(['status' => 'issued', 'issued' => $printed, 'may_edit' => false, 'may_issue' => false, 'may_annul' => true, 'version' => 2]);
    $audit = ($this->audits)('clinical.prescription_issued')->sole();
    expect($audit->subject_id)->toBe($id)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);

    $this->putJson('/api/v1/clinic', [
        'trade_name' => 'Clínica Sorriso Vivo',
        'commercial_phone' => '(19) 3000-1234',
        'time_zone' => 'America/Sao_Paulo',
        'commercial_address' => ['cep' => '13010-000', 'street' => 'Rua Nova', 'number' => '5', 'complement' => null, 'district' => 'Centro', 'city' => 'Campinas', 'state' => 'SP'],
    ])->assertSuccessful();
    InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['name' => 'Mariana Lopes Souza']));
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $this->maria->value)->update(['name' => 'Maria Teles Prado']));

    expect($this->getJson("/api/v1/prescriptions/{$id}")->assertOk()->json('data'))->toMatchArray(['issued' => $printed, 'professional_name' => 'Maria Teles']);

    ($this->change)($id, ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PRESCRIPTION_NOT_DRAFT');
    $this->deleteJson("/api/v1/prescriptions/{$id}", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PRESCRIPTION_NOT_DRAFT');
});

test('RN-PRO-046: only the Professional of the prescription issues it, once, and at the version seen', function (): void {
    $ruis = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    $this->postJson("/api/v1/prescriptions/{$ruis}/issue", ['version' => 2])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->postJson("/api/v1/prescriptions/{$ruis}/issue", ['version' => 1])->assertForbidden()->assertJsonPath('code', 'PRESCRIPTION_ISSUE_NOT_ALLOWED');

    ($this->as)($this->rui);
    $this->postJson("/api/v1/prescriptions/{$ruis}/issue", ['version' => 2])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->postJson("/api/v1/prescriptions/{$ruis}/issue", ['version' => 1])->assertOk()->assertJsonPath('data.issued.license_state', 'RJ')->assertJsonPath('data.issued.professional_name', 'Rui Almeida');
    $this->postJson("/api/v1/prescriptions/{$ruis}/issue", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PRESCRIPTION_NOT_DRAFT');
    expect(($this->audits)('clinical.prescription_issued'))->toHaveCount(1);
});

test('CA-PRO-005: a Professional without a CRO/UF does not issue a prescription: PROFESSIONAL_LICENSE_REQUIRED, and the draft stays', function (): void {
    $id = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $this->rui->value)->update(['cro_number' => null, 'cro_state' => null]));
    ($this->as)($this->rui);

    $this->postJson("/api/v1/prescriptions/{$id}/issue", ['version' => 1])->assertUnprocessable()->assertJsonPath('code', 'PROFESSIONAL_LICENSE_REQUIRED');

    expect($this->getJson("/api/v1/prescriptions/{$id}")->json('data'))->toMatchArray(['status' => 'draft', 'issued' => null, 'version' => 1])
        ->and(($this->audits)('clinical.prescription_issued'))->toHaveCount(0);
});

test('RN-PRO-046: a draft is removed without a reason; it leaves the record and the removal is audited', function (): void {
    $id = ($this->draft)()->json('data.id');

    $this->deleteJson("/api/v1/prescriptions/{$id}", ['version' => 2])->assertConflict();
    $this->deleteJson("/api/v1/prescriptions/{$id}", ['version' => 1])->assertNoContent();

    expect(($this->list)())->toBe([]);
    $this->getJson("/api/v1/prescriptions/{$id}")->assertNotFound()->assertJsonPath('code', 'PRESCRIPTION_NOT_FOUND');
    expect(json_decode(($this->audits)('clinical.prescription_removed')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
    $row = InTenant::run($this->clinic, static fn () => DB::table('clinical.prescriptions')->where('prescription_id', $id)->first());
    expect($row->removed_by)->toBe($this->maria->value)->and($row->removed_at)->not->toBeNull();
});

test('RN-PRO-046: the Professional of the prescription or the titular annuls it with a reason; it stays as annulled', function (): void {
    $id = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    $draftOnly = ($this->draft)()->json('data.id');
    StoredPrescription::issue($this->clinic, new Uuid($id));

    $this->postJson("/api/v1/prescriptions/{$draftOnly}/annul", ['version' => 1, 'reason' => 'Erro.'])->assertUnprocessable()->assertJsonPath('code', 'PRESCRIPTION_NOT_ISSUED');
    expect(($this->codes)($this->postJson("/api/v1/prescriptions/{$id}/annul", ['version' => 2, 'reason' => ' '])->assertUnprocessable()))->toBe([['REASON_REQUIRED', 'reason']]);

    ($this->permissions)($this->joana, ['clinical.view', 'clinical.documents']);
    ($this->as)($this->joana);
    $this->postJson("/api/v1/prescriptions/{$id}/annul", ['version' => 2, 'reason' => 'Erro.'])->assertForbidden()->assertJsonPath('code', 'PRESCRIPTION_ANNUL_NOT_ALLOWED');

    ($this->as)($this->rui);
    $data = $this->postJson("/api/v1/prescriptions/{$id}/annul", ['version' => 2, 'reason' => 'Dose errada.'])->assertOk()->json('data');

    expect($data)->toMatchArray([
        'status' => 'annulled',
        'annulled' => ['by' => $this->rui->value, 'by_name' => 'Rui Almeida', 'at' => '2026-12-24T09:02:00-03:00', 'reason' => 'Dose errada.'],
        'may_annul' => false,
        'version' => 3,
    ]);
    $this->postJson("/api/v1/prescriptions/{$id}/annul", ['version' => 3, 'reason' => 'De novo.'])->assertUnprocessable()->assertJsonPath('code', 'PRESCRIPTION_ANNULLED');
    expect(json_decode(($this->audits)('clinical.prescription_annulled')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);

    $byTitular = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    StoredPrescription::issue($this->clinic, new Uuid($byTitular));
    expect($this->getJson("/api/v1/prescriptions/{$byTitular}")->json('data.may_annul'))->toBeTrue();
    ($this->as)($this->maria);
    expect($this->getJson("/api/v1/prescriptions/{$byTitular}")->json('data.may_annul'))->toBeTrue();
    $this->postJson("/api/v1/prescriptions/{$byTitular}/annul", ['version' => 2, 'reason' => 'Paciente errado.'])->assertOk()->assertJsonPath('data.annulled.by', $this->maria->value);
});

test('RN-PRO-046: the prescriptions of a patient come newest first, annulled ones included, and the reading is audited without content', function (): void {
    $older = ($this->draft)()->json('data.id');
    $newer = ($this->draft)()->json('data.id');
    StoredPrescription::issue($this->clinic, new Uuid($older));
    $this->postJson("/api/v1/prescriptions/{$older}/annul", ['version' => 2, 'reason' => 'Erro.'])->assertOk();
    $other = AppointmentInput::patient($this->clinic, 'Juliana Prado');
    ($this->draft)([], $other)->assertCreated();

    expect(array_column(($this->list)(), 'id'))->toBe([$newer, $older])
        ->and(array_column(($this->list)(), 'status'))->toBe(['draft', 'annulled']);

    $audit = ($this->audits)('clinical.prescriptions_viewed')->first();
    expect($audit->subject_type)->toBe('patients.patient')
        ->and($audit->subject_id)->toBe($this->mariana->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['prescriptions' => 2]);

    $this->getJson("/api/v1/prescriptions/{$newer}")->assertOk()->assertJsonPath('data.id', $newer);
    $read = ($this->audits)('clinical.prescription_viewed')->sole();
    expect($read->subject_id)->toBe($newer)->and(json_decode($read->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
});

test('RN-GER-009: without clinical.view there is no reading and nothing is audited; without clinical.documents there is no draft, change, removal, issue nor annulment', function (): void {
    $id = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    $issued = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    StoredPrescription::issue($this->clinic, new Uuid($issued));

    ($this->permissions)($this->rui, ['clinical.documents']);
    ($this->as)($this->rui);
    $this->getJson("/api/v1/patients/{$this->mariana->value}/prescriptions")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.view');
    $this->getJson("/api/v1/prescriptions/{$id}")->assertForbidden();

    ($this->as)($this->maria);
    ($this->permissions)($this->rui, ['clinical.view']);
    ($this->as)($this->rui);
    ($this->draft)()->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.documents');
    ($this->change)($id, ['version' => 1])->assertForbidden();
    $this->deleteJson("/api/v1/prescriptions/{$id}", ['version' => 1])->assertForbidden();
    $this->postJson("/api/v1/prescriptions/{$id}/issue", ['version' => 1])->assertForbidden();
    $this->postJson("/api/v1/prescriptions/{$issued}/annul", ['version' => 2, 'reason' => 'Erro.'])->assertForbidden();

    foreach (['prescriptions_viewed', 'prescription_viewed', 'prescription_changed', 'prescription_removed', 'prescription_issued', 'prescription_annulled'] as $action) {
        expect(($this->audits)("clinical.{$action}"))->toHaveCount(0);
    }
});

test('RN-PRO-046: a removed or unknown patient has no prescriptions to draft or read; theirs are not found', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $id = ($this->draft)([], $removed)->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    ($this->draft)([], $removed)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/patients/{$removed->value}/prescriptions")->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/prescriptions/{$id}")->assertNotFound()->assertJsonPath('code', 'PRESCRIPTION_NOT_FOUND');
    ($this->change)($id, ['version' => 1])->assertNotFound()->assertJsonPath('code', 'PRESCRIPTION_NOT_FOUND');
    $this->postJson("/api/v1/prescriptions/{$id}/issue", ['version' => 1])->assertNotFound()->assertJsonPath('code', 'PRESCRIPTION_NOT_FOUND');
    $this->deleteJson("/api/v1/prescriptions/{$id}", ['version' => 1])->assertNotFound();
    ($this->draft)([], Uuid::generate($this->clock))->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
});

test('RN-PRO-041: a prescription and a certificate are different documents: neither is found as the other', function (): void {
    $prescription = ($this->draft)()->json('data.id');
    $certificate = CertificateInput::draft($this->clinic, $this->mariana, $this->maria);

    $this->getJson("/api/v1/prescriptions/{$certificate->value}")->assertNotFound()->assertJsonPath('code', 'PRESCRIPTION_NOT_FOUND');
    $this->getJson("/api/v1/certificates/{$prescription}")->assertNotFound()->assertJsonPath('code', 'CERTIFICATE_NOT_FOUND');
    expect(array_column(($this->list)(), 'id'))->toBe([$prescription])
        ->and(array_column($this->getJson("/api/v1/patients/{$this->mariana->value}/certificates")->json('data'), 'id'))->toBe([$certificate->value]);
});

test('ADR-0010: the application role never deletes a prescription, and the table refuses an empty one, an annulled draft or a removed issued one', function (): void {
    $id = ($this->draft)()->json('data.id');

    $refused = fn (string $sql, string $error): bool => InTenant::run($this->clinic, static function () use ($sql, $id, $error): bool {
        try {
            DB::transaction(static fn () => DB::statement($sql, [$id]));
        } catch (QueryException $exception) {
            return str_contains($exception->getMessage(), $error);
        }

        return false;
    });

    expect($refused('DELETE FROM clinical.prescriptions WHERE prescription_id = ?', 'permission denied'))->toBeTrue()
        ->and($refused("UPDATE clinical.prescriptions SET items = '[]' WHERE prescription_id = ?", 'prescriptions_items_check'))->toBeTrue()
        ->and($refused("UPDATE clinical.prescriptions SET annulled_at = now(), annulled_by = clinic_id, annul_reason = 'x' WHERE prescription_id = ?", 'prescriptions_annulled_check'))->toBeTrue()
        ->and($refused('UPDATE clinical.prescriptions SET issued_at = now() WHERE prescription_id = ?', 'prescriptions_issued_check'))->toBeTrue();
});

test('RN-PRO-049: issuing a certificate and a prescription keeps the same printed data, read the same way', function (): void {
    $prescription = ($this->draft)()->json('data.id');
    $certificate = CertificateInput::draft($this->clinic, $this->mariana, $this->maria);

    $rx = $this->postJson("/api/v1/prescriptions/{$prescription}/issue", ['version' => 1])->assertOk()->json('data.issued');
    $cert = $this->postJson("/api/v1/certificates/{$certificate->value}/issue", ['version' => 1])->assertOk()->json('data.issued');

    unset($rx['at'], $cert['at']);
    expect($rx)->toBe($cert);
});

test('RN-GER-008: a body of the wrong shape is refused before the rules, each field named', function (): void {
    $wrong = ($this->draft)([
        'professional_id' => ['x'],
        'items' => [['medication' => ['x'], 'concentration' => 1, 'presentation' => str_repeat('p', 2001), 'posology' => str_repeat('x', 5001), 'use' => str_repeat('u', 31)], 'texto'],
        'guidance' => str_repeat('g', 10001),
    ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(array_map(static fn (array $v): array => [$v['field'], $v['code']], $wrong->json('violations')))->toBe([
        ['professional_id', 'STRING'],
        ['guidance', 'MAX'],
        ['items.1', 'ARRAY'],
        ['items.0.medication', 'STRING'],
        ['items.0.concentration', 'STRING'],
        ['items.0.presentation', 'MAX'],
        ['items.0.posology', 'MAX'],
        ['items.0.use', 'MAX'],
    ]);

    expect(($this->codes)(($this->draft)(['items' => 'Dipirona'])->assertUnprocessable()))->toBe([['ARRAY', 'items']])
        ->and(($this->codes)(($this->draft)(['items' => array_fill(0, 101, ($this->item)())])->assertUnprocessable()))->toBe([['MAX', 'items']])
        ->and(($this->codes)(($this->draft)(['professional_id' => str_repeat('a', 101)])->assertUnprocessable()))->toBe([['MAX', 'professional_id']])
        ->and(($this->codes)(($this->draft)(['items' => [($this->item)(['medication' => str_repeat('m', 2001), 'use' => ['x']])], 'guidance' => ['x']])->assertUnprocessable()))->toBe([['STRING', 'guidance'], ['MAX', 'items.0.medication'], ['STRING', 'items.0.use']])
        ->and(($this->codes)(($this->draft)(['items' => [($this->item)(['concentration' => str_repeat('c', 2001), 'presentation' => ['x'], 'posology' => ['x']])]])->assertUnprocessable()))->toBe([['MAX', 'items.0.concentration'], ['STRING', 'items.0.presentation'], ['STRING', 'items.0.posology']])
        ->and(($this->draft)(['professional_id' => null, 'guidance' => null, 'items' => [['medication' => 'AAS', 'concentration' => null, 'presentation' => null, 'posology' => null, 'use' => 'internal']]])->assertCreated()->json('data.items.0.medication'))->toBe('AAS');
    ($this->change)(($this->draft)()->json('data.id'), ['version' => 'um'])->assertUnprocessable()->assertJsonPath('violations.0.field', 'version');
});
