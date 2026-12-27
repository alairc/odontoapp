<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Notes\AddClinicalNoteAddendum;
use OdontoApp\ClinicalRecords\Application\Notes\AnnulClinicalNote;
use OdontoApp\ClinicalRecords\Application\Notes\ClinicalNotesDesk;
use OdontoApp\ClinicalRecords\Application\Notes\ClinicalNoteView;
use OdontoApp\ClinicalRecords\Application\Notes\CorrectClinicalNote;
use OdontoApp\ClinicalRecords\Application\Notes\ListClinicalNotes;
use OdontoApp\ClinicalRecords\Application\Notes\RecordClinicalNote;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresClinicalNoteRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Evolutions and addenda of a patient (RN-PRO-001 to 007, D-073, ADR-0010).
 * Today is Sunday, 2026-12-20, 09:00 in São Paulo. Maria Teles is the titular
 * and a Professional; Rui Almeida is a Professional; Joana is a collaborator.
 */

mutates(
    RecordClinicalNote::class,
    AddClinicalNoteAddendum::class,
    CorrectClinicalNote::class,
    AnnulClinicalNote::class,
    ListClinicalNotes::class,
    ClinicalNotesDesk::class,
    ClinicalNoteView::class,
    PostgresClinicalNoteRepository::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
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
    $this->record = function (array $body, ?Uuid $patient = null): TestResponse {
        $response = $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/clinical-notes', $body);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->list = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/clinical-notes")->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
});

test('RN-PRO-001: a Professional records an evolution with the day of the visit and the text; the author is who recorded it', function (): void {
    $response = ($this->record)(['date' => '2026-12-18', 'text' => "Anestesia infiltrativa.\nRestauração em resina no 26."])->assertCreated();

    expect($response->json('data'))->toMatchArray([
        'patient_id' => $this->mariana->value,
        'kind' => 'evolution',
        'addendum_of' => null,
        'appointment' => null,
        'date' => '2026-12-18',
        'text' => "Anestesia infiltrativa.\nRestauração em resina no 26.",
        'author_id' => $this->maria->value,
        'author_name' => 'Maria Teles',
        'recorded_at' => '2026-12-20T09:00:00-03:00',
        'editable_until' => '2026-12-21T09:00:00-03:00',
        'corrected' => false,
        'versions' => [],
        'annulled' => null,
        'may_correct' => true,
        'may_annul' => true,
        'may_add_addendum' => true,
        'version' => 1,
    ]);

    $audit = ($this->audits)('clinical.note_recorded')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'appointment_id' => null]);
});

test('RN-PRO-001: the day is required and never after today; the text is required; every broken field comes at once', function (): void {
    expect(($this->codes)(($this->record)(['date' => '2026-12-21', 'text' => '  '])->assertStatus(422)))
        ->toBe([['CLINICAL_NOTE_DATE_IN_FUTURE', 'date'], ['CLINICAL_TEXT_REQUIRED', 'text']])
        ->and(($this->codes)(($this->record)([])->assertStatus(422)))
        ->toBe([['DATE_INVALID', 'date'], ['CLINICAL_TEXT_REQUIRED', 'text']]);

    ($this->record)(['date' => '2026-12-20', 'text' => 'Hoje vale.'])->assertCreated();
});

test('RN-PRO-002: the text takes up to 5,000 characters', function (): void {
    ($this->record)(['date' => '2026-12-20', 'text' => str_repeat('a', 5000)])->assertCreated();

    expect(($this->codes)(($this->record)(['date' => '2026-12-20', 'text' => str_repeat('a', 5001)])->assertStatus(422)))
        ->toBe([['CLINICAL_TEXT_TOO_LONG', 'text']]);
});

test('RN-PRO-001: only a Professional records an evolution; a collaborator with clinical.write is refused (D-073)', function (): void {
    ($this->as)($this->joana);

    ($this->record)(['date' => '2026-12-20', 'text' => 'Texto.'])->assertForbidden()->assertJsonPath('code', 'CLINICAL_NOTE_PROFESSIONAL_REQUIRED');
    expect(($this->audits)('clinical.note_recorded'))->toHaveCount(0);
});

test('RN-PRO-001: a patient removed, or unknown, has no record to write or read', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    ($this->record)(['date' => '2026-12-20', 'text' => 'Texto.'], $removed)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/patients/{$removed->value}/clinical-notes")->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    ($this->record)(['date' => '2026-12-20', 'text' => 'Texto.'], new Uuid('0193b4c2-0000-7000-8000-00000000dead'))->assertNotFound();
});

test('RN-PRO-004: the author corrects within 24 hours; the list shows the versions with date, who and why', function (): void {
    $id = ($this->record)(['date' => '2026-12-19', 'text' => 'Restauração no 26.'])->json('data.id');
    $this->clock->advance('PT23H58M');

    $response = $this->putJson("/api/v1/clinical-notes/{$id}", ['version' => 1, 'date' => '2026-12-20', 'text' => 'Restauração no 27.', 'reason' => 'Dente errado'])->assertOk();

    expect($response->json('data'))->toMatchArray(['date' => '2026-12-20', 'text' => 'Restauração no 27.', 'corrected' => true, 'version' => 2, 'may_correct' => true])
        ->and($response->json('data.versions'))->toBe([[
            'number' => 1,
            'date' => '2026-12-19',
            'text' => 'Restauração no 26.',
            'replaced_by' => $this->maria->value,
            'replaced_by_name' => 'Maria Teles',
            'replaced_at' => '2026-12-21T08:59:00-03:00',
            'reason' => 'Dente errado',
        ]]);

    expect(($this->list)()[0]['versions'])->toHaveCount(1);
    expect(json_decode(($this->audits)('clinical.note_corrected')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'versions' => 1]);
});

test('RN-PRO-004: after 24 hours not even the author corrects; another user never does (CA-PRO-006)', function (): void {
    $id = ($this->record)(['date' => '2026-12-20', 'text' => 'Texto original.'])->json('data.id');
    $body = ['version' => 1, 'date' => '2026-12-20', 'text' => 'Outro.', 'reason' => 'Motivo'];

    ($this->as)($this->rui);
    $this->putJson("/api/v1/clinical-notes/{$id}", $body)->assertForbidden()->assertJsonPath('code', 'CLINICAL_NOTE_EDIT_NOT_ALLOWED');
    expect(($this->list)()[0]['may_correct'])->toBeFalse();

    ($this->as)($this->maria);
    $this->clock->advance('PT23H59M');
    expect(($this->list)()[0]['may_correct'])->toBeFalse();
    $this->putJson("/api/v1/clinical-notes/{$id}", $body)->assertStatus(422)->assertJsonPath('code', 'CLINICAL_NOTE_LOCKED');

    expect(($this->list)()[0])->toMatchArray(['text' => 'Texto original.', 'versions' => [], 'version' => 1]);
});

test('RN-PRO-004: a correction needs the reason, the day and the text, all at once, and the version seen', function (): void {
    $id = ($this->record)(['date' => '2026-12-20', 'text' => 'Texto.'])->json('data.id');

    expect(($this->codes)($this->putJson("/api/v1/clinical-notes/{$id}", ['version' => 1, 'date' => '2027-01-01', 'text' => '', 'reason' => ' '])->assertStatus(422)))
        ->toBe([['CLINICAL_NOTE_DATE_IN_FUTURE', 'date'], ['CLINICAL_TEXT_REQUIRED', 'text'], ['REASON_REQUIRED', 'reason']]);

    $this->putJson("/api/v1/clinical-notes/{$id}", ['version' => 1, 'date' => '2026-12-20', 'text' => 'Novo.', 'reason' => 'Ajuste'])->assertOk();
    $this->putJson("/api/v1/clinical-notes/{$id}", ['version' => 1, 'date' => '2026-12-20', 'text' => 'De novo.', 'reason' => 'Ajuste'])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');
});

test('RN-PRO-005: the titular annuls another author\'s evolution with a reason; it stays in the list, annulled', function (): void {
    ($this->as)($this->rui);
    $id = ($this->record)(['date' => '2026-12-20', 'text' => 'Evolução do paciente errado.'])->json('data.id');

    ($this->as)($this->maria);
    expect(($this->list)()[0])->toMatchArray(['may_annul' => true, 'may_correct' => false, 'author_name' => 'Rui Almeida']);
    $this->clock->advance('P10D');
    $response = $this->postJson("/api/v1/clinical-notes/{$id}/annul", ['version' => 1, 'reason' => 'Registrada no paciente errado'])->assertOk();

    expect($response->json('data.annulled'))->toBe(['by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-30T09:01:00-03:00', 'reason' => 'Registrada no paciente errado'])
        ->and($response->json('data'))->toMatchArray(['may_annul' => false, 'may_correct' => false, 'may_add_addendum' => false, 'text' => 'Evolução do paciente errado.']);

    expect(($this->list)())->toHaveCount(1);
    $this->postJson("/api/v1/clinical-notes/{$id}/annul", ['version' => 2, 'reason' => 'De novo'])->assertStatus(422)->assertJsonPath('code', 'CLINICAL_NOTE_ANNULLED');
    expect(($this->audits)('clinical.note_annulled'))->toHaveCount(1);
});

test('RN-PRO-005: someone who is neither the author nor the titular does not annul; the reason is required', function (): void {
    $id = ($this->record)(['date' => '2026-12-20', 'text' => 'Texto.'])->json('data.id');

    ($this->as)($this->rui);
    expect(($this->list)()[0]['may_annul'])->toBeFalse();
    $this->postJson("/api/v1/clinical-notes/{$id}/annul", ['version' => 1, 'reason' => 'Motivo'])->assertForbidden()->assertJsonPath('code', 'CLINICAL_NOTE_ANNUL_NOT_ALLOWED');

    ($this->as)($this->maria);
    expect(($this->codes)($this->postJson("/api/v1/clinical-notes/{$id}/annul", ['version' => 1])->assertStatus(422)))->toBe([['REASON_REQUIRED', 'reason']]);
});

test('RN-PRO-004: two corrections keep two versions, read back from the database oldest first, with their days', function (): void {
    $id = ($this->record)(['date' => '2026-12-18', 'text' => 'Primeiro.'])->json('data.id');
    $this->putJson("/api/v1/clinical-notes/{$id}", ['version' => 1, 'date' => '2026-12-19', 'text' => 'Segundo.', 'reason' => 'Ajuste 1'])->assertOk();
    $this->putJson("/api/v1/clinical-notes/{$id}", ['version' => 2, 'date' => '2026-12-20', 'text' => 'Terceiro.', 'reason' => 'Ajuste 2'])->assertOk();

    $note = ($this->list)()[0];
    expect($note['text'])->toBe('Terceiro.')
        ->and(array_map(static fn (array $v): array => [$v['number'], $v['date'], $v['text'], $v['reason']], $note['versions']))
        ->toBe([[1, '2026-12-18', 'Primeiro.', 'Ajuste 1'], [2, '2026-12-19', 'Segundo.', 'Ajuste 2']]);

    $this->putJson('/api/v1/clinical-notes/0193b4c2-0000-7000-8000-00000000dead', ['version' => 1, 'date' => '2026-12-20', 'text' => 'x', 'reason' => 'y'])
        ->assertNotFound()->assertJsonPath('code', 'CLINICAL_NOTE_NOT_FOUND');
});

test('RN-PRO-005: the author who is not the titular annuls their own evolution, at the version seen; the audit names the patient', function (): void {
    ($this->as)($this->rui);
    $id = ($this->record)(['date' => '2026-12-20', 'text' => 'Duplicada.'])->json('data.id');
    expect(($this->list)()[0]['may_annul'])->toBeTrue();

    $this->postJson("/api/v1/clinical-notes/{$id}/annul", ['version' => 2, 'reason' => 'Duplicada'])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');
    $this->postJson("/api/v1/clinical-notes/{$id}/annul", ['version' => 1, 'reason' => 'Duplicada'])->assertOk()->assertJsonPath('data.annulled.by_name', 'Rui Almeida');

    expect(json_decode(($this->audits)('clinical.note_annulled')->sole()->metadata, true))->toBe(['patient_id' => $this->mariana->value]);
});

test('RN-PRO-007: anyone with clinical.write adds an addendum, also after 24 hours; it shows under the evolution, oldest first', function (): void {
    $id = ($this->record)(['date' => '2026-12-19', 'text' => 'Exodontia do 38.'])->json('data.id');
    $this->clock->advance('P2D');

    ($this->as)($this->joana);
    $first = $this->postJson("/api/v1/clinical-notes/{$id}/addenda", ['text' => 'Paciente ligou: sem dor.'])->assertCreated();
    expect($first->json('data'))->toMatchArray(['kind' => 'addendum', 'addendum_of' => $id, 'date' => null, 'author_id' => $this->joana->value, 'may_correct' => true, 'may_add_addendum' => false]);

    ($this->as)($this->maria);
    $this->clock->advance('PT1H');
    $this->postJson("/api/v1/clinical-notes/{$id}/addenda", ['text' => 'Retorno marcado.'])->assertCreated();

    $evolution = ($this->list)()[0];
    expect($evolution['id'])->toBe($id)
        ->and(array_column($evolution['addenda'], 'text'))->toBe(['Paciente ligou: sem dor.', 'Retorno marcado.'])
        ->and($evolution['addenda'][0]['may_correct'])->toBeFalse()
        ->and($evolution['addenda'][1]['may_correct'])->toBeTrue();

    expect(json_decode(($this->audits)('clinical.addendum_added')->first()->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'addendum_of' => $id]);
});

test('RN-PRO-007: an addendum is corrected by its author within 24 hours, text only; it takes no addendum; an annulled evolution takes none', function (): void {
    $id = ($this->record)(['date' => '2026-12-20', 'text' => 'Texto.'])->json('data.id');
    $addendum = $this->postJson("/api/v1/clinical-notes/{$id}/addenda", ['text' => 'Adendo.'])->json('data.id');

    $this->putJson("/api/v1/clinical-notes/{$addendum}", ['version' => 1, 'text' => 'Adendo corrigido.', 'reason' => 'Ajuste'])->assertOk()
        ->assertJsonPath('data.date', null)->assertJsonPath('data.versions.0.date', null);
    $this->postJson("/api/v1/clinical-notes/{$addendum}/addenda", ['text' => 'x'])->assertStatus(422)->assertJsonPath('code', 'CLINICAL_NOTE_IS_ADDENDUM');

    $this->postJson("/api/v1/clinical-notes/{$id}/annul", ['version' => 1, 'reason' => 'Duplicada'])->assertOk();
    $this->postJson("/api/v1/clinical-notes/{$id}/addenda", ['text' => 'y'])->assertStatus(422)->assertJsonPath('code', 'CLINICAL_NOTE_ANNULLED');
    expect(($this->codes)($this->postJson("/api/v1/clinical-notes/{$addendum}/addenda", [])->assertStatus(422)))->toBe([['CLINICAL_TEXT_REQUIRED', 'text']]);
});

test('RN-PRO-001: the list has the evolutions by day of the visit, newest first, then by recording', function (): void {
    ($this->record)(['date' => '2026-12-10', 'text' => 'A'])->assertCreated();
    ($this->record)(['date' => '2026-12-18', 'text' => 'B'])->assertCreated();
    ($this->record)(['date' => '2026-12-10', 'text' => 'C'])->assertCreated();

    expect(array_column(($this->list)(), 'text'))->toBe(['B', 'C', 'A']);
});

test('RN-GER-009: reading the evolutions is audited, without their text', function (): void {
    ($this->record)(['date' => '2026-12-20', 'text' => 'Conteúdo clínico sigiloso.'])->assertCreated();
    ($this->as)($this->rui);
    ($this->list)();

    $audit = ($this->audits)('clinical.notes_viewed')->sole();
    expect($audit->subject_type)->toBe('patients.patient')
        ->and($audit->subject_id)->toBe($this->mariana->value)
        ->and($audit->actor_id)->toBe($this->rui->value)
        ->and(json_decode($audit->metadata, true))->toBe(['evolutions' => 1])
        ->and($audit->metadata)->not->toContain('sigiloso');
});

test('RN-GER-009: without clinical.view there is no reading and nothing is audited', function (): void {
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['clinical.write']])->assertNoContent();
    ($this->as)($this->rui);

    $this->getJson("/api/v1/patients/{$this->mariana->value}/clinical-notes")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.view');
    expect(($this->audits)('clinical.notes_viewed'))->toHaveCount(0);
});

test('ADR-0010: the application role never deletes a clinical note nor changes or deletes a version', function (): void {
    $id = ($this->record)(['date' => '2026-12-20', 'text' => 'Texto.'])->json('data.id');
    $this->putJson("/api/v1/clinical-notes/{$id}", ['version' => 1, 'date' => '2026-12-20', 'text' => 'Novo.', 'reason' => 'Ajuste'])->assertOk();

    $refused = fn (string $sql): bool => InTenant::run($this->clinic, static function () use ($sql, $id): bool {
        try {
            DB::transaction(static fn () => DB::delete($sql, [$id]));
        } catch (QueryException $error) {
            return str_contains($error->getMessage(), 'permission denied');
        }

        return false;
    });

    expect($refused('DELETE FROM clinical.clinical_note_versions WHERE note_id = ?'))->toBeTrue()
        ->and($refused('DELETE FROM clinical.clinical_notes WHERE note_id = ?'))->toBeTrue()
        ->and($refused('UPDATE clinical.clinical_note_versions SET reason = \'x\' WHERE note_id = ?'))->toBeTrue();
});

test('RN-PRO-006: the form lists the active appointments of the patient on the day of the visit, on the clinic clock', function (): void {
    $morning = AppointmentInput::storedTreatment($this->clinic, $this->rui, $this->mariana, $this->maria, '2026-12-18', '08:00', '08:30');
    $late = AppointmentInput::storedTreatment($this->clinic, $this->maria, $this->mariana, $this->maria, '2026-12-18', '21:30', '22:00');
    $cancelled = AppointmentInput::storedTreatment($this->clinic, $this->maria, $this->mariana, $this->maria, '2026-12-18', '10:00', '10:30');
    AppointmentInput::storedTreatment($this->clinic, $this->maria, $this->mariana, $this->maria, '2026-12-19', '00:00', '00:30');
    AppointmentInput::storedTreatment($this->clinic, $this->maria, AppointmentInput::patient($this->clinic, 'Juliana Prado'), $this->maria, '2026-12-18', '11:00', '11:30');
    InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->where('appointment_id', $cancelled->value)->update(['status' => 'cancelled']));

    $response = $this->getJson("/api/v1/patients/{$this->mariana->value}/clinical-notes/appointments?date=2026-12-18")->assertOk();

    expect($response->json('data'))->toBe([
        ['id' => $morning->value, 'starts_at' => '2026-12-18T08:00:00-03:00', 'ends_at' => '2026-12-18T08:30:00-03:00', 'status' => 'scheduled', 'professional_id' => $this->rui->value, 'professional_name' => 'Rui Almeida'],
        ['id' => $late->value, 'starts_at' => '2026-12-18T21:30:00-03:00', 'ends_at' => '2026-12-18T22:00:00-03:00', 'status' => 'scheduled', 'professional_id' => $this->maria->value, 'professional_name' => 'Maria Teles'],
    ]);

    expect(($this->codes)($this->getJson("/api/v1/patients/{$this->mariana->value}/clinical-notes/appointments?date=2026-12-21")->assertStatus(422)))
        ->toBe([['CLINICAL_NOTE_DATE_IN_FUTURE', 'date']]);
    $this->getJson('/api/v1/patients/0193b4c2-0000-7000-8000-00000000dead/clinical-notes/appointments?date=2026-12-18')->assertNotFound();
});

test('RN-PRO-006: an evolution may be linked to an active appointment of the patient on its day; the link shows in the list and in the audit', function (): void {
    $appointment = AppointmentInput::storedTreatment($this->clinic, $this->maria, $this->mariana, $this->maria, '2026-12-18', '14:00', '14:30');

    $id = ($this->record)(['date' => '2026-12-18', 'text' => 'Restauração no 26.', 'appointment_id' => $appointment->value])->assertCreated()->json('data.id');
    ($this->record)(['date' => '2026-12-18', 'text' => 'Sem vínculo.', 'appointment_id' => ''])->assertCreated()->assertJsonPath('data.appointment', null);

    $linked = collect(($this->list)())->firstWhere('id', $id);
    expect($linked['appointment'])->toBe(['id' => $appointment->value, 'starts_at' => '2026-12-18T14:00:00-03:00'])
        ->and($linked['recorded_at'])->toBe('2026-12-20T09:00:00-03:00')
        ->and(json_decode((string) ($this->audits)('clinical.note_recorded')->first()->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'appointment_id' => $appointment->value]);
});

test('RN-PRO-006: an appointment of another day, of another patient, cancelled, unknown or malformed is refused with the other broken fields', function (): void {
    $otherDay = AppointmentInput::storedTreatment($this->clinic, $this->maria, $this->mariana, $this->maria, '2026-12-17', '14:00', '14:30');
    $otherPatient = AppointmentInput::storedTreatment($this->clinic, $this->maria, AppointmentInput::patient($this->clinic, 'Juliana Prado'), $this->maria, '2026-12-18', '15:00', '15:30');
    $cancelled = AppointmentInput::storedTreatment($this->clinic, $this->maria, $this->mariana, $this->maria, '2026-12-18', '16:00', '16:30');
    InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->where('appointment_id', $cancelled->value)->update(['status' => 'cancelled']));

    foreach ([$otherDay->value, $otherPatient->value, $cancelled->value, '0193b4c2-0000-7000-8000-00000000dead', 'abc'] as $appointment) {
        expect(($this->codes)(($this->record)(['date' => '2026-12-18', 'text' => ' ', 'appointment_id' => $appointment])->assertStatus(422)))
            ->toBe([['CLINICAL_TEXT_REQUIRED', 'text'], ['CLINICAL_NOTE_APPOINTMENT_INVALID', 'appointment_id']]);
    }

    expect(($this->codes)(($this->record)(['date' => '2026-12-31', 'text' => 'Texto.', 'appointment_id' => $otherDay->value])->assertStatus(422)))
        ->toBe([['CLINICAL_NOTE_DATE_IN_FUTURE', 'date']]);
});
