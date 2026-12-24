<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\AnamnesisDesk;
use OdontoApp\ClinicalRecords\Application\Anamnesis\AnamnesisView;
use OdontoApp\ClinicalRecords\Application\Anamnesis\RecordAnamnesis;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ReviewAnamnesis;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ShowAnamnesis;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ShowAnamnesisQuestionnaire;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ShowAnamnesisVersion;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Anamnesis;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisAnswers;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Question;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Questionnaire;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The anamnesis of a patient filled at the clinic (RN-PRO-010 to 015, D-081).
 * Today is Sunday, 2026-12-20, 09:00 in São Paulo. Maria Teles is the titular
 * and a Professional; Rui Almeida is a Professional; Joana is a collaborator.
 */

mutates(
    ShowAnamnesis::class,
    ShowAnamnesisVersion::class,
    RecordAnamnesis::class,
    ReviewAnamnesis::class,
    ShowAnamnesisQuestionnaire::class,
    AnamnesisDesk::class,
    AnamnesisView::class,
    Anamnesis::class,
    AnamnesisAnswers::class,
    Question::class,
    Questionnaire::class,
    PostgresAnamnesisRepository::class,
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
    $this->fill = function (array $answers, bool $declared = true, ?Uuid $patient = null): TestResponse {
        $response = $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/anamnesis', ['answers' => $answers, 'declared' => $declared]);
        $this->clock->advance('PT1H');

        return $response;
    };
    $this->show = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/anamnesis")->assertOk()->json('data');
    $this->byPatient = function (array $answers): string {
        $anamnesis = Anamnesis::fillByPatient(Uuid::generate($this->clock), $this->clinic, $this->mariana, Questionnaire::current()->answers($answers), true, $this->clock->now());
        InTenant::run($this->clinic, static fn () => app(AnamnesisRepository::class)->save($anamnesis));
        $this->clock->advance('PT1H');

        return $anamnesis->id()->value;
    };
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
});

test('RN-PRO-013: a patient never filled has no anamnesis, and opening the record creates none', function (): void {
    expect(($this->show)())->toBe(['current' => null, 'versions' => [], 'link' => null])
        ->and(InTenant::run($this->clinic, static fn () => DB::table('clinical.anamneses')->count()))->toBe(0);
});

test('RN-PRO-015: a collaborator with clinical.write fills it at the clinic, recording the patient\'s declaration (D-081)', function (): void {
    ($this->as)($this->joana);

    $data = ($this->fill)(['medication' => 'yes', 'medication_detail' => 'Anticoncepcional oral', 'blood_pressure' => 'normal'])->assertCreated()->json('data');

    expect($data)->toMatchArray([
        'patient_id' => $this->mariana->value,
        'questionnaire_version' => 1,
        'source' => 'clinic',
        'filled_by' => $this->joana->value,
        'filled_by_name' => 'Joana Lima',
        'filled_at' => '2026-12-20T09:00:00-03:00',
        'declared_at' => '2026-12-20T09:00:00-03:00',
        'alerts' => [],
        'reviewed' => null,
        'needs_review' => false,
        'may_review' => false,
        'current' => true,
        'version' => 1,
        'answers' => ['medication' => 'yes', 'blood_pressure' => 'normal', 'medication_detail' => 'Anticoncepcional oral'],
    ]);

    $audit = ($this->audits)('clinical.anamnesis_recorded')->sole();
    expect($audit->subject_type)->toBe('clinical.anamnesis')
        ->and($audit->subject_id)->toBe($data['id'])
        ->and($audit->actor_id)->toBe($this->joana->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'source' => 'clinic']);
});

test('RN-PRO-012: saving twice makes two versions; the record shows the newest and lists the history, newest first (CA-PRO-001)', function (): void {
    $first = ($this->fill)(['smoker' => 'yes'])->assertCreated()->json('data.id');
    ($this->as)($this->rui);
    $second = ($this->fill)(['smoker' => 'no'])->assertCreated()->json('data.id');

    $data = ($this->show)();

    expect($data['current'])->toMatchArray(['id' => $second, 'answers' => ['smoker' => 'no'], 'current' => true, 'filled_by_name' => 'Rui Almeida'])
        ->and(array_column($data['versions'], 'id'))->toBe([$second, $first])
        ->and(array_column($data['versions'], 'current'))->toBe([true, false])
        ->and(array_column($data['versions'], 'filled_at'))->toBe(['2026-12-20T10:00:00-03:00', '2026-12-20T09:00:00-03:00'])
        ->and($data['versions'][0])->not->toHaveKey('answers');

    $old = $this->getJson("/api/v1/anamnesis/{$first}")->assertOk()->json('data');
    expect($old)->toMatchArray(['id' => $first, 'current' => false, 'answers' => ['smoker' => 'yes'], 'filled_by_name' => 'Maria Teles']);
});

test('RN-PRO-010: every broken answer and the missing declaration come at once, each on its field', function (): void {
    $response = ($this->fill)([
        'smoker' => 'talvez',
        'blood_pressure' => 'altissima',
        'diseases' => ['diabetes', 'gripe'],
        'bone_conditions' => 'osteoporosis',
        'general_conditions' => str_repeat('a', 501),
        'allergy' => 'yes',
        'allergy_detail' => str_repeat('b', 201),
        'medication_detail' => ['x'],
        'last_dental_visit' => 2026,
        'shoe_size' => '38',
    ], false)->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(($this->codes)($response))->toEqualCanonicalizing([
        ['ANAMNESIS_ANSWER_UNKNOWN', 'answers.shoe_size'],
        ['ANAMNESIS_ANSWER_INVALID', 'answers.smoker'],
        ['ANAMNESIS_ANSWER_INVALID', 'answers.blood_pressure'],
        ['ANAMNESIS_ANSWER_INVALID', 'answers.diseases'],
        ['ANAMNESIS_ANSWER_INVALID', 'answers.bone_conditions'],
        ['ANAMNESIS_ANSWER_TOO_LONG', 'answers.general_conditions'],
        ['ANAMNESIS_ANSWER_TOO_LONG', 'answers.allergy_detail'],
        ['ANAMNESIS_ANSWER_INVALID', 'answers.medication_detail'],
        ['ANAMNESIS_ANSWER_INVALID', 'answers.last_dental_visit'],
        ['ANAMNESIS_DECLARATION_REQUIRED', 'declared'],
    ]);
    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.anamneses')->count()))->toBe(0);
});

test('RN-PRO-010: answers are optional and kept clean: blanks left out, details only with yes, options in order and once', function (): void {
    $data = ($this->fill)([
        'medical_treatment' => '',
        'medication' => 'no',
        'medication_detail' => 'Dipirona',
        'allergy' => null,
        'allergy_detail' => '  ',
        'diseases' => ['asthma', 'cancer', 'asthma'],
        'bone_conditions' => [],
        'general_conditions' => "  Rinite \n alérgica  ",
        'last_dental_visit' => str_repeat('c', 500),
        'anesthetic_reaction' => 'yes',
        'anesthetic_reaction_detail' => str_repeat('d', 200),
    ])->assertCreated()->json('data');

    expect($data['answers'])->toBe([
        'medication' => 'no',
        'diseases' => ['cancer', 'asthma'],
        'general_conditions' => 'Rinite alérgica',
        'anesthetic_reaction' => 'yes',
        'last_dental_visit' => str_repeat('c', 500),
        'anesthetic_reaction_detail' => str_repeat('d', 200),
    ]);

    expect(($this->fill)([])->assertCreated()->json('data.answers'))->toBe([]);
    expect(($this->fill)(['allergy_detail' => 'Látex'])->assertCreated()->json('data.answers'))->toBe([]);
});

test('RN-PRO-011: risk answers raise alerts, in the questionnaire\'s order; other answers raise none', function (): void {
    $data = ($this->fill)([
        'medication' => 'yes',
        'allergy' => 'yes',
        'allergy_detail' => 'Penicilina',
        'diseases' => ['hemophilia', 'asthma', 'heart_problems', 'diabetes', 'prolonged_bleeding'],
        'pregnant' => 'yes',
        'bone_conditions' => ['osteoporosis'],
        'bisphosphonates' => ['zometa', 'actonel'],
        'smoker' => 'yes',
        'anesthetic_reaction' => 'yes',
    ])->assertCreated()->json('data');

    expect($data['alerts'])->toBe([
        'Alergia: Penicilina',
        'Problemas cardíacos',
        'Diabetes',
        'Sangramento abundante ou prolongado',
        'Hemofilia',
        'Gravidez',
        'Bisfosfonato: Actonel',
        'Bisfosfonato: Zometa',
        'Reação a anestésico',
    ]);

    expect(($this->fill)(['allergy' => 'yes', 'pregnant' => 'no', 'anesthetic_reaction' => 'yes', 'anesthetic_reaction_detail' => 'Taquicardia'])->json('data.alerts'))
        ->toBe(['Alergia', 'Reação a anestésico: Taquicardia']);
});

test('RN-PRO-014: a version the patient filled counts at once and stays not reviewed until a Professional reviews it, without changing it', function (): void {
    ($this->fill)(['smoker' => 'no'])->assertCreated();
    $id = ($this->byPatient)(['allergy' => 'yes', 'allergy_detail' => 'Dipirona']);

    ($this->as)($this->joana);
    expect(($this->show)()['current'])->toMatchArray([
        'id' => $id, 'source' => 'patient', 'filled_by' => null, 'filled_by_name' => null,
        'alerts' => ['Alergia: Dipirona'], 'needs_review' => true, 'may_review' => false, 'reviewed' => null,
    ]);
    $this->postJson("/api/v1/anamnesis/{$id}/review")->assertForbidden()->assertJsonPath('code', 'ANAMNESIS_PROFESSIONAL_REQUIRED');

    ($this->as)($this->rui);
    expect(($this->show)()['current']['may_review'])->toBeTrue();
    $reviewed = $this->postJson("/api/v1/anamnesis/{$id}/review")->assertOk()->json('data');

    expect($reviewed)->toMatchArray([
        'id' => $id,
        'reviewed' => ['by' => $this->rui->value, 'by_name' => 'Rui Almeida', 'at' => '2026-12-20T11:00:00-03:00'],
        'needs_review' => false,
        'may_review' => false,
        'current' => true,
        'answers' => ['allergy' => 'yes', 'allergy_detail' => 'Dipirona'],
        'version' => 2,
    ]);
    $this->postJson("/api/v1/anamnesis/{$id}/review")->assertUnprocessable()->assertJsonPath('code', 'ANAMNESIS_REVIEW_NOT_NEEDED');

    $audit = ($this->audits)('clinical.anamnesis_reviewed')->sole();
    expect($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->rui->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
});

test('RN-PRO-014: a version filled at the clinic needs no review; an older patient version is still reviewed, and stays not current', function (): void {
    $patient = ($this->byPatient)(['smoker' => 'yes']);
    $clinic = ($this->fill)(['smoker' => 'no'])->json('data.id');

    $this->postJson("/api/v1/anamnesis/{$clinic}/review")->assertUnprocessable()->assertJsonPath('code', 'ANAMNESIS_REVIEW_NOT_NEEDED');
    expect($this->postJson("/api/v1/anamnesis/{$patient}/review")->assertOk()->json('data'))->toMatchArray(['current' => false, 'needs_review' => false]);
});

test('RN-PRO-014: two reviews at once: the second, made on what it read, gets a version conflict', function (): void {
    $id = new Uuid(($this->byPatient)(['smoker' => 'yes']));

    $outcome = InTenant::run($this->clinic, function () use ($id): string {
        $repository = app(AnamnesisRepository::class);
        $first = $repository->get($id);
        $second = $repository->get($id);
        $first->review($this->rui, $this->clock->now());
        $repository->save($first);
        $second->review($this->maria, $this->clock->now());

        try {
            $repository->save($second);
        } catch (DomainException $error) {
            return $error->errorCode;
        }

        return 'saved';
    });

    expect($outcome)->toBe('VERSION_CONFLICT');
});

test('RN-PRO-013: a removed or unknown patient has no anamnesis to fill or read; their versions are not found', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    $version = ($this->fill)(['smoker' => 'no'], true, $removed)->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    ($this->fill)(['smoker' => 'no'], true, $removed)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/patients/{$removed->value}/anamnesis")->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    $this->getJson("/api/v1/anamnesis/{$version}")->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_NOT_FOUND');
    $this->postJson("/api/v1/anamnesis/{$version}/review")->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_NOT_FOUND');
    $this->getJson('/api/v1/anamnesis/'.Uuid::generate($this->clock)->value)->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_NOT_FOUND');
});

test('RN-GER-009: reading the anamnesis is audited, without the answers', function (): void {
    $id = ($this->fill)(['allergy' => 'yes', 'allergy_detail' => 'Sigilosa'])->json('data.id');
    ($this->as)($this->rui);
    ($this->show)();
    $this->getJson("/api/v1/anamnesis/{$id}")->assertOk();

    $audits = ($this->audits)('clinical.anamnesis_viewed');
    expect($audits)->toHaveCount(2)
        ->and([$audits[0]->subject_type, $audits[0]->subject_id, $audits[0]->actor_id])->toBe(['patients.patient', $this->mariana->value, $this->rui->value])
        ->and(json_decode($audits[0]->metadata, true))->toEqual(['versions' => 1])
        ->and([$audits[1]->subject_type, $audits[1]->subject_id])->toBe(['clinical.anamnesis', $id])
        ->and(json_decode($audits[1]->metadata, true))->toEqual(['patient_id' => $this->mariana->value])
        ->and($audits[0]->metadata.$audits[1]->metadata)->not->toContain('Sigilosa');
});

test('RN-GER-009: without clinical.view there is no reading and nothing is audited; without clinical.write, no filling', function (): void {
    $id = ($this->fill)(['smoker' => 'no'])->json('data.id');
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['schedule.manage']])->assertNoContent();
    ($this->as)($this->rui);

    $this->getJson("/api/v1/patients/{$this->mariana->value}/anamnesis")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.view');
    $this->getJson("/api/v1/anamnesis/{$id}")->assertForbidden();
    ($this->fill)(['smoker' => 'no'])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.write');
    $this->postJson("/api/v1/anamnesis/{$id}/review")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.write');
    expect(($this->audits)('clinical.anamnesis_viewed'))->toHaveCount(0);
});

test('ADR-0010: the application role never deletes a version nor changes its answers', function (): void {
    $id = ($this->fill)(['smoker' => 'no'])->json('data.id');

    $refused = fn (string $sql): bool => InTenant::run($this->clinic, static function () use ($sql, $id): bool {
        try {
            DB::transaction(static fn () => DB::statement($sql, [$id]));
        } catch (QueryException $error) {
            return str_contains($error->getMessage(), 'permission denied');
        }

        return false;
    });

    expect($refused('DELETE FROM clinical.anamneses WHERE anamnesis_id = ?'))->toBeTrue()
        ->and($refused('UPDATE clinical.anamneses SET answers = \'{}\' WHERE anamnesis_id = ?'))->toBeTrue()
        ->and($refused('UPDATE clinical.anamneses SET source = \'patient\' WHERE anamnesis_id = ?'))->toBeTrue();
});

test('RN-PRO-010: the questionnaire is served by version, with its sections, options and which answers raise alerts', function (): void {
    ($this->as)($this->joana);
    $data = $this->getJson('/api/v1/anamnesis-questionnaire?version=1')->assertOk()->json('data');

    expect($data['version'])->toBe(1)
        ->and(array_column($data['sections'], 'title'))->toBe(['Estado de saúde geral', 'Estado de saúde bucal'])
        ->and(array_column($data['sections'][0]['questions'], 'key'))->toBe(['medical_treatment', 'medication', 'allergy', 'diseases', 'general_conditions', 'blood_pressure', 'pregnant', 'bone_conditions', 'bisphosphonates'])
        ->and(array_column($data['sections'][1]['questions'], 'key'))->toBe(['smoker', 'bruxism', 'head_pain', 'gum_bleeding', 'anesthetic_reaction', 'last_dental_visit'])
        ->and($data['sections'][0]['questions'][2])->toBe([
            'key' => 'allergy', 'group' => 'treatment', 'kind' => 'yes_no', 'label' => 'Tem alergia a algum produto?',
            'options' => [], 'detail_key' => 'allergy_detail', 'detail_label' => 'A quê?', 'alert' => true,
        ])
        ->and($data['sections'][0]['questions'][5]['options'][1])->toBe(['code' => 'high', 'label' => 'Alta', 'alert' => false])
        ->and($data['sections'][0]['questions'][3]['options'][0])->toBe(['code' => 'heart_problems', 'label' => 'Problemas cardíacos', 'alert' => true])
        ->and(array_column($data['sections'][0]['questions'], 'alert'))->toBe([false, false, true, true, false, false, true, false, true])
        ->and(array_column($data['sections'][1]['questions'], 'detail_key'))->toBe([null, null, null, null, 'anesthetic_reaction_detail', null]);

    $options = static fn (int $section, int $question): array => array_column($data['sections'][$section]['questions'][$question]['options'], 'label', 'code');
    expect($options(0, 3))->toBe([
        'heart_problems' => 'Problemas cardíacos', 'diabetes' => 'Diabetes', 'hypoglycemia' => 'Hipoglicemia', 'cancer' => 'Câncer',
        'rheumatic_fever' => 'Febre reumática', 'prolonged_bleeding' => 'Sangramento abundante ou prolongado', 'hepatitis' => 'Hepatite A, B ou C',
        'tuberculosis' => 'Tuberculose', 'emphysema' => 'Enfisema', 'asthma' => 'Asma ou bronquite', 'hemophilia' => 'Hemofilia', 'syphilis' => 'Sífilis',
        'hiv' => 'HIV', 'gastritis' => 'Gastrite', 'ulcer' => 'Úlcera', 'epilepsy' => 'Epilepsia', 'fainting' => 'Desmaios', 'seizures' => 'Convulsões',
    ])->and($options(0, 5))->toBe(['normal' => 'Normal', 'high' => 'Alta', 'low' => 'Baixa'])
        ->and($options(0, 7))->toBe([
            'bone_cancer' => 'Câncer nos ossos', 'bone_metastases' => 'Metástases ósseas', 'multiple_myeloma' => 'Mieloma múltiplo',
            'malignant_hypercalcemia' => 'Hipercalcemia maligna', 'osteogenesis_imperfecta' => 'Osteogênese imperfeita',
            'osteopenia_supplementation' => 'Osteopenia com suplementação', 'osteoporosis' => 'Osteoporose', 'paget_disease' => 'Doença de Paget',
            'rheumatoid_arthritis' => 'Artrite reumatoide',
        ])
        ->and($options(0, 8))->toBe(['actonel' => 'Actonel', 'alendil' => 'Alendil', 'aredia' => 'Aredia', 'zometa' => 'Zometa'])
        ->and(array_column($data['sections'][0]['questions'][3]['options'], 'alert', 'code'))->toBe([
            'heart_problems' => true, 'diabetes' => true, 'hypoglycemia' => false, 'cancer' => false, 'rheumatic_fever' => false,
            'prolonged_bleeding' => true, 'hepatitis' => false, 'tuberculosis' => false, 'emphysema' => false, 'asthma' => false,
            'hemophilia' => true, 'syphilis' => false, 'hiv' => false, 'gastritis' => false, 'ulcer' => false, 'epilepsy' => false,
            'fainting' => false, 'seizures' => false,
        ])
        ->and(array_column($data['sections'][1]['questions'], 'label'))->toBe([
            'É fumante?', 'Range ou aperta os dentes?', 'Tem dores na cabeça, pescoço ou face?', 'Tem sangramento na gengiva?',
            'Já teve reação a anestésico odontológico?', 'Última visita ao dentista',
        ])
        ->and(array_column($data['sections'][0]['questions'], 'group'))->toBe(['treatment', 'treatment', 'treatment', 'diseases', 'diseases', 'pressure', 'pressure', 'bones', 'bones']);

    expect($this->getJson('/api/v1/anamnesis-questionnaire')->assertOk()->json('data'))->toBe($data);
    $this->getJson('/api/v1/anamnesis-questionnaire?version=2')->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_QUESTIONNAIRE_NOT_FOUND');
    $this->getJson('/api/v1/anamnesis-questionnaire?version=um')->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_QUESTIONNAIRE_NOT_FOUND');
    $this->getJson('/api/v1/anamnesis-questionnaire?version[]=1')->assertNotFound();
});

test('RN-PRO-015: a version is never made without the patient\'s declaration, at the clinic or by the patient', function (): void {
    $answers = Questionnaire::current()->answers([]);
    $refused = static function (callable $fill): string {
        try {
            $fill();
        } catch (DomainException $error) {
            return $error->errorCode;
        }

        return 'made';
    };

    expect($refused(fn () => Anamnesis::fillAtClinic(Uuid::generate($this->clock), $this->clinic, $this->mariana, $answers, $this->maria, false, $this->clock->now())))->toBe('ANAMNESIS_DECLARATION_REQUIRED')
        ->and($refused(fn () => Anamnesis::fillByPatient(Uuid::generate($this->clock), $this->clinic, $this->mariana, $answers, false, $this->clock->now())))->toBe('ANAMNESIS_DECLARATION_REQUIRED');
});
