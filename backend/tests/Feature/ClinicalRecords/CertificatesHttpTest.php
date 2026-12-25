<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\AnnulCertificate;
use OdontoApp\ClinicalRecords\Application\Certificates\CertificatesDesk;
use OdontoApp\ClinicalRecords\Application\Certificates\CertificateView;
use OdontoApp\ClinicalRecords\Application\Certificates\ChangeCertificate;
use OdontoApp\ClinicalRecords\Application\Certificates\DraftCertificate;
use OdontoApp\ClinicalRecords\Application\Certificates\IssueCertificate;
use OdontoApp\ClinicalRecords\Application\Certificates\ListCertificates;
use OdontoApp\ClinicalRecords\Application\Certificates\RemoveCertificate;
use OdontoApp\ClinicalRecords\Application\Certificates\ShowCertificate;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresCertificateRepository;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\CertificateRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\CertificateInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Certificates of attendance (RN-PRO-041, RN-PRO-043, RN-PRO-046,
 * RN-PRO-049, D-085). Today is Thursday, 2026-12-24, 09:00 in São Paulo.
 * Maria Teles is the titular and a Professional; Rui Almeida is a
 * Professional; Joana Lima is at the reception. Issuing comes with the
 * contracts of E4-1; here an issued certificate is written by the repository.
 */

mutates(
    DraftCertificate::class,
    IssueCertificate::class,
    ChangeCertificate::class,
    RemoveCertificate::class,
    AnnulCertificate::class,
    ListCertificates::class,
    ShowCertificate::class,
    CertificatesDesk::class,
    CertificateView::class,
    CertificateRequest::class,
    PostgresCertificateRepository::class,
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
    $this->draft = function (array $body = [], ?Uuid $patient = null): TestResponse {
        $response = $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/certificates', ['date' => '2026-12-24', ...$body]);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->change = function (string $id, array $body): TestResponse {
        $response = $this->putJson("/api/v1/certificates/{$id}", ['date' => '2026-12-24', ...$body]);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->list = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/certificates")->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->permissions = fn (Uuid $user, array $keys) => $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
});

test('RN-PRO-046: a Professional drafts a certificate for themself by default; the text is composed and the draft is audited without content', function (): void {
    $response = ($this->draft)(['date' => '2026-12-23', 'start_time' => '08:30', 'end_time' => '10:00', 'leave_days' => 2, 'purpose' => 'school'])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'patient_id' => $this->mariana->value,
        'status' => 'draft',
        'professional_id' => $this->maria->value,
        'professional_name' => 'Maria Teles',
        'date' => '2026-12-23',
        'start_time' => '08:30',
        'end_time' => '10:00',
        'leave_days' => 2,
        'purpose' => 'school',
        'other_purpose' => null,
        'cid' => null,
        'cid_consent' => null,
        'text' => 'Atesto, para fins escolares, que Mariana Lopes esteve em meu consultório em 23/12/2026, das 08:30 às 10:00, para tratamento odontológico. O(a) paciente deverá ficar afastado(a) de suas atividades por 2 dias, a partir de 23/12/2026.',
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

    $audit = ($this->audits)('clinical.certificate_drafted')->sole();
    expect($audit->subject_type)->toBe('clinical.certificate')
        ->and($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'professional_id' => $this->maria->value])
        ->and($audit->metadata)->not->toContain('escolares');

    expect(($this->list)())->toHaveCount(1)
        ->and(($this->list)()[0])->toBe($response->json('data'));
});

test('RN-PRO-046: the reception, with clinical.documents, drafts for a Professional it chooses; it may not issue it', function (): void {
    ($this->permissions)($this->joana, ['clinical.view', 'clinical.documents']);
    ($this->as)($this->joana);

    expect(($this->codes)(($this->draft)()->assertUnprocessable()))->toBe([['CERTIFICATE_PROFESSIONAL_REQUIRED', 'professional_id']])
        ->and(($this->codes)(($this->draft)(['professional_id' => $this->joana->value])->assertUnprocessable()))->toBe([['CERTIFICATE_PROFESSIONAL_INVALID', 'professional_id']])
        ->and(($this->codes)(($this->draft)(['professional_id' => 'nao-e-id'])->assertUnprocessable()))->toBe([['UUID_INVALID', 'professional_id']]);
    expect(($this->codes)(($this->draft)(['professional_id' => ''])->assertUnprocessable()))->toBe([['CERTIFICATE_PROFESSIONAL_REQUIRED', 'professional_id']])
        ->and(($this->draft)(['professional_id' => $this->rui->value, 'cid' => '   '])->assertCreated()->json('data.cid'))->toBeNull();

    $data = ($this->draft)(['professional_id' => $this->rui->value])->assertCreated()->json('data');

    expect($data)->toMatchArray(['professional_id' => $this->rui->value, 'professional_name' => 'Rui Almeida', 'created_by' => $this->joana->value, 'may_edit' => true, 'may_issue' => false]);
});

test('RN-PRO-043: every broken field is answered at once, the missing consent to the ICD code included', function (): void {
    $response = ($this->draft)([
        'professional_id' => Uuid::generate($this->clock)->value,
        'date' => '2026-12-25',
        'start_time' => '10:00',
        'end_time' => '09:00',
        'leave_days' => 91,
        'purpose' => 'other',
        'cid' => 'K08.1',
    ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(($this->codes)($response))->toBe([
        ['CERTIFICATE_PROFESSIONAL_INVALID', 'professional_id'],
        ['CERTIFICATE_DATE_IN_FUTURE', 'date'],
        ['CERTIFICATE_PERIOD_INVALID', 'end_time'],
        ['CERTIFICATE_LEAVE_DAYS_INVALID', 'leave_days'],
        ['CERTIFICATE_OTHER_PURPOSE_REQUIRED', 'other_purpose'],
        ['CERTIFICATE_CID_CONSENT_REQUIRED', 'cid_consent'],
    ]);
    expect(($this->list)())->toBe([]);
});

test('RN-PRO-043: with an ICD code and the consent marked, the certificate keeps who marked it and when, while the code stays', function (): void {
    $data = ($this->draft)(['cid' => 'k08.1', 'cid_consent' => true, 'purpose' => 'other', 'other_purpose' => 'de comprovação no clube'])->assertCreated()->json('data');

    expect($data['cid'])->toBe('K08.1')
        ->and($data['cid_consent'])->toBe(['by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T09:00:00-03:00'])
        ->and($data['text'])->toBe('Atesto, para fins de comprovação no clube, que Mariana Lopes esteve em meu consultório em 24/12/2026, para tratamento odontológico. O(a) paciente deverá ficar em repouso no dia 24/12/2026. CID: K08.1.');

    ($this->permissions)($this->joana, ['clinical.view', 'clinical.documents']);
    ($this->as)($this->joana);
    $changed = ($this->change)($data['id'], ['version' => 1, 'professional_id' => $this->maria->value, 'cid' => 'K08.1', 'cid_consent' => true, 'leave_days' => 1])->assertOk()->json('data');

    expect($changed['cid_consent'])->toBe($data['cid_consent'])
        ->and($changed['leave_days'])->toBe(1)
        ->and($changed['other_purpose'])->toBeNull()
        ->and($changed['purpose'])->toBe('work');

    $other = ($this->change)($data['id'], ['version' => 2, 'professional_id' => $this->maria->value, 'cid' => 'K02', 'cid_consent' => true])->assertOk()->json('data');
    expect($other['cid_consent'])->toBe(['by' => $this->joana->value, 'by_name' => 'Joana Lima', 'at' => '2026-12-24T09:02:00-03:00']);

    $none = ($this->change)($data['id'], ['version' => 3, 'professional_id' => $this->maria->value])->assertOk()->json('data');
    expect($none['cid'])->toBeNull()->and($none['cid_consent'])->toBeNull();
});

test('RN-PRO-046: any user with clinical.documents changes a draft; the version guards against a change made first; it is audited', function (): void {
    $id = ($this->draft)()->json('data.id');
    ($this->permissions)($this->joana, ['clinical.view', 'clinical.documents']);
    ($this->as)($this->joana);

    $data = ($this->change)($id, ['version' => 1, 'professional_id' => $this->rui->value, 'leave_days' => 3])->assertOk()->json('data');

    expect($data)->toMatchArray([
        'professional_id' => $this->rui->value,
        'leave_days' => 3,
        'created_by' => $this->maria->value,
        'updated_at' => '2026-12-24T09:01:00-03:00',
        'version' => 2,
    ]);
    ($this->change)($id, ['version' => 1, 'professional_id' => $this->rui->value, 'date' => 'ontem'])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    expect(($this->codes)(($this->change)($id, ['version' => 2, 'professional_id' => $this->rui->value, 'date' => 'ontem'])->assertUnprocessable()))->toBe([['DATE_INVALID', 'date']]);

    $audit = ($this->audits)('clinical.certificate_changed')->sole();
    expect($audit->actor_id)->toBe($this->joana->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'professional_id' => $this->rui->value]);
});

test('RN-PRO-046: an issued certificate is not changed nor removed; it shows what it kept and who may annul it (RN-PRO-049)', function (): void {
    $id = ($this->draft)()->json('data.id');
    CertificateInput::issue($this->clinic, new Uuid($id));

    ($this->change)($id, ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'CERTIFICATE_NOT_DRAFT');
    $this->deleteJson("/api/v1/certificates/{$id}", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'CERTIFICATE_NOT_DRAFT');

    $data = $this->getJson("/api/v1/certificates/{$id}")->assertOk()->json('data');
    expect($data)->toMatchArray([
        'status' => 'issued',
        'professional_name' => 'Maria Teles',
        'issued' => ['at' => '2026-12-24T09:01:00-03:00', ...CertificateInput::issuedData('2026-12-24')->toArray()],
        'may_edit' => false,
        'may_issue' => false,
        'may_annul' => true,
        'version' => 2,
    ]);

    ($this->as)($this->rui);
    expect($this->getJson("/api/v1/certificates/{$id}")->json('data.may_annul'))->toBeFalse();
});

test('RN-PRO-046: a draft is removed without a reason; it leaves the record and the removal is audited', function (): void {
    $id = ($this->draft)()->json('data.id');

    $this->deleteJson("/api/v1/certificates/{$id}", ['version' => 2])->assertConflict();
    $this->deleteJson("/api/v1/certificates/{$id}", ['version' => 1])->assertNoContent();

    expect(($this->list)())->toBe([]);
    $this->getJson("/api/v1/certificates/{$id}")->assertNotFound()->assertJsonPath('code', 'CERTIFICATE_NOT_FOUND');
    expect(json_decode(($this->audits)('clinical.certificate_removed')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
    $row = InTenant::run($this->clinic, static fn () => DB::table('clinical.certificates')->where('certificate_id', $id)->first());
    expect($row->removed_by)->toBe($this->maria->value)->and($row->removed_at)->not->toBeNull();
});

test('RN-PRO-046: the Professional of the certificate or the titular annuls it with a reason; it stays as annulled', function (): void {
    $id = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    $draftOnly = ($this->draft)()->json('data.id');
    CertificateInput::issue($this->clinic, new Uuid($id));

    $this->postJson("/api/v1/certificates/{$draftOnly}/annul", ['version' => 1, 'reason' => 'Erro.'])->assertUnprocessable()->assertJsonPath('code', 'CERTIFICATE_NOT_ISSUED');
    expect(($this->codes)($this->postJson("/api/v1/certificates/{$id}/annul", ['version' => 2, 'reason' => ' '])->assertUnprocessable()))->toBe([['REASON_REQUIRED', 'reason']]);

    ($this->as)($this->joana);
    $this->postJson("/api/v1/certificates/{$id}/annul", ['version' => 2, 'reason' => 'Erro.'])->assertForbidden()->assertJsonPath('code', 'CERTIFICATE_ANNUL_NOT_ALLOWED');

    ($this->as)($this->rui);
    $data = $this->postJson("/api/v1/certificates/{$id}/annul", ['version' => 2, 'reason' => 'Data errada.'])->assertOk()->json('data');

    expect($data)->toMatchArray([
        'status' => 'annulled',
        'annulled' => ['by' => $this->rui->value, 'by_name' => 'Rui Almeida', 'at' => '2026-12-24T09:02:00-03:00', 'reason' => 'Data errada.'],
        'may_annul' => false,
        'version' => 3,
    ]);
    $this->postJson("/api/v1/certificates/{$id}/annul", ['version' => 3, 'reason' => 'De novo.'])->assertUnprocessable()->assertJsonPath('code', 'CERTIFICATE_ANNULLED');
    expect(json_decode(($this->audits)('clinical.certificate_annulled')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);

    $byTitular = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    CertificateInput::issue($this->clinic, new Uuid($byTitular));
    ($this->as)($this->maria);
    $this->postJson("/api/v1/certificates/{$byTitular}/annul", ['version' => 2, 'reason' => 'Paciente errado.'])->assertOk()->assertJsonPath('data.annulled.by', $this->maria->value);
});

test('RN-PRO-046: the certificates of a patient come newest attendance first, annulled ones included, and the reading is audited without content', function (): void {
    $older = ($this->draft)(['date' => '2026-12-20'])->json('data.id');
    $newer = ($this->draft)(['date' => '2026-12-23'])->json('data.id');
    $sameDayLater = ($this->draft)(['date' => '2026-12-23'])->json('data.id');
    CertificateInput::issue($this->clinic, new Uuid($older));
    $this->postJson("/api/v1/certificates/{$older}/annul", ['version' => 2, 'reason' => 'Erro.'])->assertOk();
    $other = AppointmentInput::patient($this->clinic, 'Juliana Prado');
    ($this->draft)([], $other)->assertCreated();

    expect(array_column(($this->list)(), 'id'))->toBe([$sameDayLater, $newer, $older])
        ->and(array_column(($this->list)(), 'status'))->toBe(['draft', 'draft', 'annulled']);

    $audit = ($this->audits)('clinical.certificates_viewed')->first();
    expect($audit->subject_type)->toBe('patients.patient')
        ->and($audit->subject_id)->toBe($this->mariana->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['certificates' => 3]);

    $this->getJson("/api/v1/certificates/{$newer}")->assertOk()->assertJsonPath('data.id', $newer);
    $read = ($this->audits)('clinical.certificate_viewed')->sole();
    expect($read->subject_id)->toBe($newer)->and(json_decode($read->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
});

test('RN-GER-009: without clinical.view there is no reading and nothing is audited; without clinical.documents there is no draft, change, removal nor annulment', function (): void {
    $id = ($this->draft)()->json('data.id');
    $issued = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    CertificateInput::issue($this->clinic, new Uuid($issued));

    ($this->permissions)($this->rui, ['clinical.documents']);
    ($this->as)($this->rui);
    $this->getJson("/api/v1/patients/{$this->mariana->value}/certificates")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.view');
    $this->getJson("/api/v1/certificates/{$id}")->assertForbidden();

    ($this->as)($this->maria);
    ($this->permissions)($this->rui, ['clinical.view']);
    ($this->as)($this->rui);
    ($this->draft)()->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.documents');
    ($this->change)($id, ['version' => 1])->assertForbidden();
    $this->deleteJson("/api/v1/certificates/{$id}", ['version' => 1])->assertForbidden();
    $this->postJson("/api/v1/certificates/{$issued}/annul", ['version' => 2, 'reason' => 'Erro.'])->assertForbidden();

    expect(($this->audits)('clinical.certificates_viewed'))->toHaveCount(0)
        ->and(($this->audits)('clinical.certificate_viewed'))->toHaveCount(0)
        ->and(($this->audits)('clinical.certificate_changed'))->toHaveCount(0)
        ->and(($this->audits)('clinical.certificate_removed'))->toHaveCount(0)
        ->and(($this->audits)('clinical.certificate_annulled'))->toHaveCount(0);
});

test('RN-PRO-046: a removed or unknown patient has no certificates to draft or read; theirs are not found', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $id = ($this->draft)([], $removed)->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    ($this->draft)([], $removed)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/patients/{$removed->value}/certificates")->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/certificates/{$id}")->assertNotFound()->assertJsonPath('code', 'CERTIFICATE_NOT_FOUND');
    ($this->change)($id, ['version' => 1])->assertNotFound()->assertJsonPath('code', 'CERTIFICATE_NOT_FOUND');
    $this->deleteJson("/api/v1/certificates/{$id}", ['version' => 1])->assertNotFound();
    ($this->draft)([], Uuid::generate($this->clock))->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
});

test('ADR-0010: the application role never deletes a certificate, and the table refuses an annulled draft or a removed issued one', function (): void {
    $id = ($this->draft)()->json('data.id');

    $refused = fn (string $sql, string $error): bool => InTenant::run($this->clinic, static function () use ($sql, $id, $error): bool {
        try {
            DB::transaction(static fn () => DB::statement($sql, [$id]));
        } catch (QueryException $exception) {
            return str_contains($exception->getMessage(), $error);
        }

        return false;
    });

    expect($refused('DELETE FROM clinical.certificates WHERE certificate_id = ?', 'permission denied'))->toBeTrue()
        ->and($refused("UPDATE clinical.certificates SET annulled_at = now(), annulled_by = clinic_id, annul_reason = 'x' WHERE certificate_id = ?", 'certificates_annulled_check'))->toBeTrue()
        ->and($refused("UPDATE clinical.certificates SET cid = 'K08' WHERE certificate_id = ?", 'certificates_cid_consent_check'))->toBeTrue();
});

test('RN-PRO-049: the Professional issues the draft, which keeps the patient, the CRO/UF, the clinic and the day as they were; it is audited', function (): void {
    $id = ($this->draft)()->json('data.id');

    $data = $this->postJson("/api/v1/certificates/{$id}/issue", ['version' => 1])->assertOk()->json('data');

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
    expect(json_decode(($this->audits)('clinical.certificate_issued')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);

    $this->putJson('/api/v1/clinic', [
        'trade_name' => 'Clínica Sorriso Vivo',
        'commercial_phone' => '(19) 3000-1234',
        'time_zone' => 'America/Sao_Paulo',
        'commercial_address' => ['cep' => '13010-000', 'street' => 'Rua Nova', 'number' => '5', 'complement' => null, 'district' => 'Centro', 'city' => 'Campinas', 'state' => 'SP'],
    ])->assertSuccessful();
    InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['name' => 'Mariana Lopes Souza']));

    $later = $this->getJson("/api/v1/certificates/{$id}")->assertOk()->json('data');
    expect($later['issued'])->toBe($printed)
        ->and($later['text'])->toContain('que Mariana Lopes esteve');
});

test('RN-PRO-046: only the Professional of the certificate issues it, once, and at the version seen', function (): void {
    $ruis = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    $this->postJson("/api/v1/certificates/{$ruis}/issue", ['version' => 1])->assertForbidden()->assertJsonPath('code', 'CERTIFICATE_ISSUE_NOT_ALLOWED');

    ($this->permissions)($this->joana, ['clinical.view', 'clinical.documents']);
    ($this->as)($this->joana);
    $this->postJson("/api/v1/certificates/{$ruis}/issue", ['version' => 1])->assertForbidden()->assertJsonPath('code', 'CERTIFICATE_ISSUE_NOT_ALLOWED');

    ($this->as)($this->rui);
    $this->postJson("/api/v1/certificates/{$ruis}/issue", ['version' => 2])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->postJson("/api/v1/certificates/{$ruis}/issue", ['version' => 1])->assertOk()->assertJsonPath('data.issued.license_state', 'RJ')->assertJsonPath('data.issued.professional_name', 'Rui Almeida');
    $this->postJson("/api/v1/certificates/{$ruis}/issue", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'CERTIFICATE_NOT_DRAFT');
    expect(($this->audits)('clinical.certificate_issued'))->toHaveCount(1);
});

test('CA-PRO-005: a Professional without a CRO/UF does not issue: PROFESSIONAL_LICENSE_REQUIRED, and the draft stays', function (): void {
    $id = ($this->draft)(['professional_id' => $this->rui->value])->json('data.id');
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $this->rui->value)->update(['cro_number' => null, 'cro_state' => null]));
    ($this->as)($this->rui);

    $this->postJson("/api/v1/certificates/{$id}/issue", ['version' => 1])->assertUnprocessable()->assertJsonPath('code', 'PROFESSIONAL_LICENSE_REQUIRED');

    expect($this->getJson("/api/v1/certificates/{$id}")->json('data'))->toMatchArray(['status' => 'draft', 'issued' => null, 'version' => 1])
        ->and(($this->audits)('clinical.certificate_issued'))->toHaveCount(0);
});
