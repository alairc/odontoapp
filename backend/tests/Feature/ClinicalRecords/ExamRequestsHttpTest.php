<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Exams\AnnulExamRequest;
use OdontoApp\ClinicalRecords\Application\Exams\ExamRequestsDesk;
use OdontoApp\ClinicalRecords\Application\Exams\ExamRequestView;
use OdontoApp\ClinicalRecords\Application\Exams\ListExamRequests;
use OdontoApp\ClinicalRecords\Application\Exams\RemoveExamRequest;
use OdontoApp\ClinicalRecords\Application\Exams\RequestExams;
use OdontoApp\ClinicalRecords\Application\Exams\ShowExamRequest;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresExamRequestRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Exam requests of a patient (RN-PRO-021, RN-PRO-023, D-074, D-082). Today is
 * Thursday, 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular and a
 * Professional; Rui Almeida is a Professional; Joana Lima is at the reception.
 */

mutates(
    RequestExams::class,
    ListExamRequests::class,
    ShowExamRequest::class,
    RemoveExamRequest::class,
    AnnulExamRequest::class,
    ExamRequestsDesk::class,
    ExamRequestView::class,
    PostgresExamRequestRepository::class,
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
    $this->catalog = ExamCatalogInput::stored($this->clinic, 'Radiografias', [
        'Radiografia panorâmica' => true,
        'Radiografia periapical' => true,
        'Telerradiografia lateral' => false,
    ])['exams'];
    $this->exam = fn (string $name): string => $this->catalog[$name]->value;
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->request = function (array $body, ?Uuid $patient = null): TestResponse {
        $response = $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/exam-requests', $body);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->valid = fn (array $overrides = []): array => [
        'date' => '2026-12-24',
        'exam_ids' => [($this->exam)('Radiografia panorâmica')],
        ...$overrides,
    ];
    $this->list = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/exam-requests")->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
});

test('RN-PRO-021: a Professional requests exams for themself by default, with the names as they are and the note; it is audited', function (): void {
    $response = ($this->request)([
        'date' => '2026-12-23',
        'exam_ids' => [($this->exam)('Radiografia periapical'), ($this->exam)('Radiografia panorâmica')],
        'note' => "  Região do 36.\r\nTrazer a radiografia anterior.  ",
    ])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'patient_id' => $this->mariana->value,
        'requester_id' => $this->maria->value,
        'requester_name' => 'Maria Teles',
        'date' => '2026-12-23',
        'exams' => [
            ['id' => ($this->exam)('Radiografia periapical'), 'name' => 'Radiografia periapical'],
            ['id' => ($this->exam)('Radiografia panorâmica'), 'name' => 'Radiografia panorâmica'],
        ],
        'note' => "Região do 36.\nTrazer a radiografia anterior.",
        'recorded_by' => $this->maria->value,
        'recorded_by_name' => 'Maria Teles',
        'recorded_at' => '2026-12-24T09:00:00-03:00',
        'result_files' => 0,
        'annulled' => null,
        'may_remove' => true,
        'may_annul' => false,
        'version' => 1,
    ]);

    $audit = ($this->audits)('clinical.exams_requested')->sole();
    expect($audit->subject_type)->toBe('clinical.exam_request')
        ->and($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'requester_id' => $this->maria->value, 'exams' => 2])
        ->and($audit->metadata)->not->toContain('Região')
        ->and($audit->metadata)->not->toContain('panorâmica');

    expect(($this->list)())->toHaveCount(1)
        ->and(($this->list)()[0])->toBe($response->json('data'));
});

test('D-074: the reception, with clinical.write, requests for a Professional it chooses; without one, or with a non-Professional, it is refused', function (): void {
    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => ['clinical.write']])->assertNoContent();
    ($this->as)($this->joana);

    expect(($this->codes)(($this->request)(($this->valid)())->assertUnprocessable()))->toBe([['EXAM_REQUESTER_REQUIRED', 'requester_id']])
        ->and(($this->codes)(($this->request)(($this->valid)(['requester_id' => '']))->assertUnprocessable()))->toBe([['EXAM_REQUESTER_REQUIRED', 'requester_id']])
        ->and(($this->codes)(($this->request)(($this->valid)(['requester_id' => $this->joana->value]))->assertUnprocessable()))->toBe([['EXAM_REQUESTER_INVALID', 'requester_id']])
        ->and(($this->codes)(($this->request)(($this->valid)(['requester_id' => 'rui']))->assertUnprocessable()))->toBe([['UUID_INVALID', 'requester_id']]);

    $response = ($this->request)(($this->valid)(['requester_id' => $this->rui->value]))->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'requester_id' => $this->rui->value,
        'requester_name' => 'Rui Almeida',
        'recorded_by' => $this->joana->value,
        'recorded_by_name' => 'Joana Lima',
    ]);
});

test('D-074: a Professional may also request for another Professional of the clinic', function (): void {
    ($this->request)(($this->valid)(['requester_id' => $this->rui->value]))->assertCreated()->assertJsonPath('data.requester_id', $this->rui->value);
});

test('RN-PRO-021: every broken field is answered at once: day in the future, no exam, note too long', function (): void {
    $response = ($this->request)(['date' => '2026-12-25', 'exam_ids' => [], 'note' => str_repeat('a', 1001)])->assertUnprocessable();

    expect($response->json('code'))->toBe('VALIDATION_FAILED')
        ->and(($this->codes)($response))->toBe([
            ['EXAM_REQUEST_DATE_IN_FUTURE', 'date'],
            ['EXAM_REQUEST_EXAMS_REQUIRED', 'exam_ids'],
            ['EXAM_REQUEST_NOTE_TOO_LONG', 'note'],
        ])
        ->and(($this->codes)(($this->request)(['date' => null])->assertUnprocessable()))->toBe([
            ['DATE_INVALID', 'date'],
            ['EXAM_REQUEST_EXAMS_REQUIRED', 'exam_ids'],
        ]);

    expect(($this->list)())->toBe([])
        ->and(($this->audits)('clinical.exams_requested'))->toHaveCount(0);
});

test('RN-PRO-020: only active exams of the clinic catalog are requested, each once', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');
    $foreign = ExamCatalogInput::stored($other['clinic'], 'Radiografias', ['Radiografia oclusal' => true])['exams']['Radiografia oclusal'];

    $response = ($this->request)(($this->valid)(['exam_ids' => [
        ($this->exam)('Radiografia panorâmica'),
        ($this->exam)('Telerradiografia lateral'),
        $foreign->value,
        'exame',
    ]]))->assertUnprocessable();

    expect(($this->codes)($response))->toBe([
        ['UUID_INVALID', 'exam_ids.3'],
        ['CATALOG_EXAM_INACTIVE', 'exam_ids.1'],
        ['CATALOG_EXAM_NOT_FOUND', 'exam_ids.2'],
    ])
        ->and($response->json('violations.1.message'))->toBe('O exame "Telerradiografia lateral" está inativo no catálogo.');

    $panoramic = ($this->exam)('Radiografia panorâmica');
    expect(($this->codes)(($this->request)(($this->valid)(['exam_ids' => [$panoramic, $panoramic]]))->assertUnprocessable()))->toBe([['EXAM_REQUEST_EXAM_REPEATED', 'exam_ids']]);
});

test('RN-PRO-020: renaming or inactivating the catalog exam later leaves the request as it was', function (): void {
    $id = ($this->request)(($this->valid)())->assertCreated()->json('data.id');
    $group = InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_groups')->value('group_id'));
    $this->putJson("/api/v1/exam-groups/{$group}/exams/".($this->exam)('Radiografia panorâmica'), ['version' => 1, 'name' => 'Panorâmica digital', 'active' => false])->assertOk();

    $this->getJson("/api/v1/exam-requests/{$id}")->assertOk()
        ->assertJsonPath('data.exams', [['id' => ($this->exam)('Radiografia panorâmica'), 'name' => 'Radiografia panorâmica']]);
});

test('PRD-004: the requests of a patient come newest day first, annulled ones included, and the reading is audited without content', function (): void {
    $older = ($this->request)(($this->valid)(['date' => '2026-12-10', 'note' => 'Observação sigilosa.']))->json('data.id');
    $newer = ($this->request)(($this->valid)(['date' => '2026-12-22']))->json('data.id');
    $sameDayLater = ($this->request)(($this->valid)(['date' => '2026-12-22']))->json('data.id');
    ExamRequestInput::withResults($this->clinic, new Uuid($older));
    $this->postJson("/api/v1/exam-requests/{$older}/annul", ['version' => 1, 'reason' => 'Paciente errado.'])->assertOk();
    $other = AppointmentInput::patient($this->clinic, 'Juliana Prado');
    ($this->request)(($this->valid)(), $other)->assertCreated();
    ($this->as)($this->rui);

    expect(array_column(($this->list)(), 'id'))->toBe([$sameDayLater, $newer, $older]);

    $audit = ($this->audits)('clinical.exam_requests_viewed')->sole();
    expect($audit->subject_type)->toBe('patients.patient')
        ->and($audit->subject_id)->toBe($this->mariana->value)
        ->and($audit->actor_id)->toBe($this->rui->value)
        ->and(json_decode($audit->metadata, true))->toBe(['requests' => 3])
        ->and($audit->metadata)->not->toContain('sigilosa');
});

test('PRD-004: one request is read with clinical.view, and the reading is audited', function (): void {
    $id = ($this->request)(($this->valid)())->json('data.id');
    ($this->as)($this->rui);

    $this->getJson("/api/v1/exam-requests/{$id}")->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.requester_name', 'Maria Teles');

    $audit = ($this->audits)('clinical.exam_request_viewed')->sole();
    expect($audit->subject_type)->toBe('clinical.exam_request')
        ->and($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->rui->value)
        ->and(json_decode($audit->metadata, true))->toBe(['patient_id' => $this->mariana->value]);
});

test('RN-GER-009: without clinical.view there is no reading and nothing is audited', function (): void {
    $id = ($this->request)(($this->valid)())->json('data.id');
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['clinical.write']])->assertNoContent();
    ($this->as)($this->rui);

    $this->getJson("/api/v1/patients/{$this->mariana->value}/exam-requests")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.view');
    $this->getJson("/api/v1/exam-requests/{$id}")->assertForbidden();
    expect(($this->audits)('clinical.exam_requests_viewed'))->toHaveCount(0)
        ->and(($this->audits)('clinical.exam_request_viewed'))->toHaveCount(0);
});

test('D-082: a request without results is removed without a reason; it leaves the record and the removal is audited', function (): void {
    $id = ($this->request)(($this->valid)())->json('data.id');
    $kept = ($this->request)(($this->valid)())->json('data.id');
    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => ['clinical.write', 'clinical.view']])->assertNoContent();
    ($this->as)($this->joana);

    $this->deleteJson("/api/v1/exam-requests/{$id}", ['version' => 2])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->deleteJson("/api/v1/exam-requests/{$id}", ['version' => 1])->assertNoContent();

    expect(array_column(($this->list)(), 'id'))->toBe([$kept]);
    $this->getJson("/api/v1/exam-requests/{$id}")->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
    $this->deleteJson("/api/v1/exam-requests/{$id}", ['version' => 2])->assertNotFound();

    $row = InTenant::run($this->clinic, static fn () => DB::table('clinical.exam_requests')->where('request_id', $id)->first());
    expect($row->removed_by)->toBe($this->joana->value)
        ->and($row->removed_at)->not->toBeNull()
        ->and($row->version)->toBe(2);

    $audit = ($this->audits)('clinical.exam_request_removed')->sole();
    expect($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->joana->value)
        ->and(json_decode($audit->metadata, true))->toBe(['patient_id' => $this->mariana->value]);
});

test('RN-PRO-023: a request with results is not removed: it is annulled with a reason and stays visible', function (): void {
    $id = ($this->request)(($this->valid)())->json('data.id');
    ExamRequestInput::withResults($this->clinic, new Uuid($id), 2);

    $this->deleteJson("/api/v1/exam-requests/{$id}", ['version' => 1])->assertUnprocessable()->assertJsonPath('code', 'EXAM_REQUEST_HAS_RESULTS');
    expect(($this->list)()[0])->toMatchArray(['result_files' => 2, 'may_remove' => false, 'may_annul' => true]);

    $missing = $this->postJson("/api/v1/exam-requests/{$id}/annul", ['version' => 1, 'reason' => '  '])->assertUnprocessable();
    expect(($this->codes)($missing))->toBe([['REASON_REQUIRED', 'reason']]);

    ($this->as)($this->rui);
    $response = $this->postJson("/api/v1/exam-requests/{$id}/annul", ['version' => 1, 'reason' => 'Exame pedido  para o paciente errado.'])->assertOk();

    expect($response->json('data'))->toMatchArray([
        'annulled' => ['by' => $this->rui->value, 'by_name' => 'Rui Almeida', 'at' => '2026-12-24T09:01:00-03:00', 'reason' => 'Exame pedido para o paciente errado.'],
        'may_remove' => false,
        'may_annul' => false,
        'version' => 2,
    ]);
    expect(($this->list)()[0]['annulled']['reason'])->toBe('Exame pedido para o paciente errado.');

    $this->postJson("/api/v1/exam-requests/{$id}/annul", ['version' => 2, 'reason' => 'De novo.'])->assertUnprocessable()->assertJsonPath('code', 'EXAM_REQUEST_ANNULLED');
    $this->postJson("/api/v1/exam-requests/{$id}/annul", ['version' => 1, 'reason' => 'De novo.'])->assertConflict();

    $audit = ($this->audits)('clinical.exam_request_annulled')->sole();
    expect($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->rui->value)
        ->and(json_decode($audit->metadata, true))->toBe(['patient_id' => $this->mariana->value]);
});

test('RN-PRO-023: a request without results is not annulled: it is removed', function (): void {
    $id = ($this->request)(($this->valid)())->json('data.id');

    $this->postJson("/api/v1/exam-requests/{$id}/annul", ['version' => 1, 'reason' => 'Não precisa mais.'])->assertUnprocessable()->assertJsonPath('code', 'EXAM_REQUEST_WITHOUT_RESULTS');
    expect(($this->audits)('clinical.exam_request_annulled'))->toHaveCount(0);
});

test('D-082: a removed or unknown patient has no requests to make or read; their requests are not found', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $id = ($this->request)(($this->valid)(), $removed)->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    ($this->request)(($this->valid)(), $removed)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/patients/{$removed->value}/exam-requests")->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/exam-requests/{$id}")->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
    $this->deleteJson("/api/v1/exam-requests/{$id}", ['version' => 1])->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
    $this->postJson('/api/v1/patients/'.Uuid::generate($this->clock)->value.'/exam-requests', ($this->valid)())->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
});

test('ADR-0010: the application role never deletes an exam request nor changes its exams', function (): void {
    $id = ($this->request)(($this->valid)())->json('data.id');

    $refused = fn (string $sql): bool => InTenant::run($this->clinic, static function () use ($sql, $id): bool {
        try {
            DB::transaction(static fn () => DB::statement($sql, [$id]));
        } catch (QueryException $error) {
            return str_contains($error->getMessage(), 'permission denied');
        }

        return false;
    });

    expect($refused('DELETE FROM clinical.exam_requests WHERE request_id = ?'))->toBeTrue()
        ->and($refused('DELETE FROM clinical.exam_request_exams WHERE request_id = ?'))->toBeTrue()
        ->and($refused("UPDATE clinical.exam_request_exams SET name = 'Outro exame' WHERE request_id = ?"))->toBeTrue();
});

test('D-082: without clinical.write there is no request, removal nor annulment', function (): void {
    $id = ($this->request)(($this->valid)())->json('data.id');
    $annullable = ($this->request)(($this->valid)())->json('data.id');
    ExamRequestInput::withResults($this->clinic, new Uuid($annullable));
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['clinical.view']])->assertNoContent();
    ($this->as)($this->rui);

    ($this->request)(($this->valid)())->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.write');
    $this->deleteJson("/api/v1/exam-requests/{$id}", ['version' => 1])->assertForbidden();
    $this->postJson("/api/v1/exam-requests/{$annullable}/annul", ['version' => 1, 'reason' => 'Paciente errado.'])->assertForbidden();

    expect(($this->list)())->toHaveCount(2)
        ->and(($this->audits)('clinical.exam_request_removed'))->toHaveCount(0)
        ->and(($this->audits)('clinical.exam_request_annulled'))->toHaveCount(0);
});
