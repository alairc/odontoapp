<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\AnamnesisLinks;
use OdontoApp\ClinicalRecords\Application\Anamnesis\AnamnesisLinkSettings;
use OdontoApp\ClinicalRecords\Application\Anamnesis\InspectAnamnesisLink;
use OdontoApp\ClinicalRecords\Application\Anamnesis\IssueAnamnesisLink;
use OdontoApp\ClinicalRecords\Application\Anamnesis\RevokeAnamnesisLink;
use OdontoApp\ClinicalRecords\Application\Anamnesis\ShowAnamnesis;
use OdontoApp\ClinicalRecords\Application\Anamnesis\SubmitAnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLink;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisLinkToken;
use OdontoApp\ClinicalRecords\Infrastructure\Mail\MailAnamnesisLinkMailer;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisLinkLocator;
use OdontoApp\ClinicalRecords\Infrastructure\Persistence\PostgresAnamnesisLinkRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The link for the patient to fill the anamnesis online (RN-PRO-016 to 018,
 * D-081, CA-PRO-002). Today is Sunday, 2026-12-20, 09:00 in São Paulo. Maria
 * Teles is the titular; Rui Almeida is a Professional; Joana is a
 * collaborator. The patient opens the page without login.
 */

mutates(
    IssueAnamnesisLink::class,
    RevokeAnamnesisLink::class,
    InspectAnamnesisLink::class,
    SubmitAnamnesisLink::class,
    AnamnesisLinks::class,
    AnamnesisLinkSettings::class,
    ShowAnamnesis::class,
    AnamnesisLink::class,
    AnamnesisLinkToken::class,
    PostgresAnamnesisLinkRepository::class,
    PostgresAnamnesisLinkLocator::class,
    MailAnamnesisLinkMailer::class,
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
    $this->mariana = AppointmentInput::patient($this->clinic, 'Mariana Lopes da Silva');
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->joana);
    $this->issue = fn (array $body = [], ?Uuid $patient = null): TestResponse => $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/anamnesis-links', $body);
    $this->tokenOf = static fn (TestResponse $response): string => substr((string) $response->json('data.url'), -43);
    $this->guest = function (): void {
        $this->app['auth']->forgetGuards();
    };
    $this->inspect = fn (string $token): TestResponse => $this->postJson('/api/v1/anamnesis-link/inspect', ['token' => $token]);
    $this->submit = fn (string $token, array $answers = ['smoker' => 'no'], bool $declared = true): TestResponse => $this->postJson('/api/v1/anamnesis-link/submit', ['token' => $token, 'answers' => $answers, 'declared' => $declared]);
    $this->show = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/anamnesis")->assertOk()->json('data');
    $this->expired = static fn (TestResponse $response): TestResponse => $response->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_LINK_EXPIRED')->assertJsonPath('detail', 'Este link expirou.');
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->mails = static fn (): array => app('mailer')->getSymfonyTransport()->messages()->map(static fn (SentMessage $sent): Email => $sent->getOriginalMessage())->all();
});

test('RN-PRO-016: anyone with clinical.write issues a link of 72 hours; only the token\'s hash is kept and the URL comes back only now (D-081)', function (): void {
    $response = ($this->issue)()->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
    $token = ($this->tokenOf)($response);

    expect($response->json('data'))->toMatchArray([
        'url' => rtrim((string) config('app.url'), '/').'/anamnese/'.$token,
        'issued_at' => '2026-12-20T09:00:00-03:00',
        'expires_at' => '2026-12-23T09:00:00-03:00',
        'emailed_to' => null,
        'email_failed' => false,
    ])->and($token)->toMatch('/^[A-Za-z0-9_-]{43}$/');

    $row = InTenant::run($this->clinic, static fn () => DB::table('clinical.anamnesis_links')->sole());
    expect($row->token_hash)->toBe(hash('sha256', $token))
        ->and(json_encode($row))->not->toContain($token)
        ->and($row->issued_by)->toBe($this->joana->value);

    expect(($this->show)()['link'])->toBe(['id' => $response->json('data.id'), 'issued_at' => '2026-12-20T09:00:00-03:00', 'expires_at' => '2026-12-23T09:00:00-03:00', 'expired' => false]);

    $audit = ($this->audits)('clinical.anamnesis_link_issued')->sole();
    expect($audit->subject_id)->toBe($response->json('data.id'))
        ->and($audit->actor_id)->toBe($this->joana->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'replaced_link_id' => null, 'emailed' => false])
        ->and($audit->metadata)->not->toContain($token);
});

test('RN-PRO-016: the page shows only the first name, the clinic, the expiry and the questions, without login', function (): void {
    $token = ($this->tokenOf)(($this->issue)());
    ($this->guest)();

    $data = ($this->inspect)($token)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');

    expect(array_keys($data))->toBe(['first_name', 'clinic_name', 'expires_at', 'questionnaire'])
        ->and($data['first_name'])->toBe('Mariana')
        ->and($data['clinic_name'])->toBe('Clínica Sorriso')
        ->and($data['expires_at'])->toBe('2026-12-23T09:00:00-03:00')
        ->and($data['questionnaire']['version'])->toBe(1)
        ->and(json_encode($data))->not->toContain('Lopes');
});

test('RN-PRO-016: the link lasts 72 hours; after that it does not open and the record shows it expired', function (): void {
    $token = ($this->tokenOf)(($this->issue)());

    $this->clock->advance('PT71H59M59S');
    ($this->inspect)($token)->assertOk();
    $this->clock->advance('PT1S');
    ($this->expired)(($this->inspect)($token));
    ($this->expired)(($this->submit)($token));

    expect(($this->show)()['link']['expired'])->toBeTrue();
});

test('RN-PRO-016: a new link revokes the patient\'s open one (D-081)', function (): void {
    $first = ($this->issue)();
    $this->clock->advance('PT1H');
    $second = ($this->issue)()->assertCreated();

    ($this->expired)(($this->inspect)(($this->tokenOf)($first)));
    ($this->inspect)(($this->tokenOf)($second))->assertOk();

    $revoked = InTenant::run($this->clinic, fn () => DB::table('clinical.anamnesis_links')->where('link_id', $first->json('data.id'))->sole());
    expect([$revoked->revoked_by, $revoked->revoked_at])->toBe([$this->joana->value, '2026-12-20 13:00:00+00'])
        ->and(($this->show)()['link']['id'])->toBe($second->json('data.id'))
        ->and(json_decode(($this->audits)('clinical.anamnesis_link_issued')[1]->metadata, true)['replaced_link_id'])->toBe($first->json('data.id'));
});

test('RN-PRO-016: a link is revoked while not used; then it does not open, and it is not revoked twice', function (): void {
    $response = ($this->issue)();
    $id = $response->json('data.id');

    $version = fn (): int => (int) InTenant::run($this->clinic, static fn () => DB::table('clinical.anamnesis_links')->where('link_id', $id)->value('version'));
    expect($version())->toBe(1);
    $this->postJson("/api/v1/anamnesis-links/{$id}/revoke")->assertNoContent();
    expect($version())->toBe(2);

    ($this->expired)(($this->inspect)(($this->tokenOf)($response)));
    $this->postJson("/api/v1/anamnesis-links/{$id}/revoke")->assertUnprocessable()->assertJsonPath('code', 'ANAMNESIS_LINK_NOT_OPEN');
    $this->postJson('/api/v1/anamnesis-links/'.Uuid::generate($this->clock)->value.'/revoke')->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_LINK_NOT_FOUND');
    expect(($this->show)()['link'])->toBeNull();

    $audit = ($this->audits)('clinical.anamnesis_link_revoked')->sole();
    expect([$audit->subject_id, $audit->actor_id])->toBe([$id, $this->joana->value])
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
});

test('CA-PRO-002: the patient sends the answers once: they become the current version, not reviewed; the second time the link is expired', function (): void {
    $issued = ($this->issue)();
    $token = ($this->tokenOf)($issued);
    ($this->guest)();
    $this->clock->advance('PT2H');

    expect(($this->submit)($token, ['allergy' => 'yes', 'allergy_detail' => 'Látex'])->assertCreated()->json('data'))
        ->toBe(['first_name' => 'Mariana', 'clinic_name' => 'Clínica Sorriso']);
    ($this->expired)(($this->submit)($token));
    ($this->expired)(($this->inspect)($token));

    ($this->as)($this->rui);
    $data = ($this->show)();
    expect($data['current'])->toMatchArray([
        'source' => 'patient', 'filled_by' => null, 'filled_at' => '2026-12-20T11:00:00-03:00', 'declared_at' => '2026-12-20T11:00:00-03:00',
        'alerts' => ['Alergia: Látex'], 'needs_review' => true, 'may_review' => true, 'answers' => ['allergy' => 'yes', 'allergy_detail' => 'Látex'],
    ])->and($data['link'])->toBeNull();

    $row = InTenant::run($this->clinic, static fn () => DB::table('clinical.anamnesis_links')->sole());
    expect([$row->used_at, $row->anamnesis_id])->toBe(['2026-12-20 14:00:00+00', $data['current']['id']]);

    $audit = ($this->audits)('clinical.anamnesis_recorded')->sole();
    expect([$audit->subject_id, $audit->actor_id])->toBe([$data['current']['id'], null])
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'source' => 'patient', 'link_id' => $issued->json('data.id')]);
});

test('RN-PRO-015: by the link the declaration is required; broken answers come at once and leave the link open', function (): void {
    $token = ($this->tokenOf)(($this->issue)());
    ($this->guest)();

    $response = ($this->submit)($token, ['smoker' => 'talvez', 'shoe_size' => '38'], false)->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations')))->toEqualCanonicalizing([
        ['ANAMNESIS_ANSWER_UNKNOWN', 'answers.shoe_size'],
        ['ANAMNESIS_ANSWER_INVALID', 'answers.smoker'],
        ['ANAMNESIS_DECLARATION_REQUIRED', 'declared'],
    ]);
    ($this->inspect)($token)->assertOk();
    ($this->submit)($token)->assertCreated();
});

test('RN-PRO-017: a malformed, unknown or missing token, or a link of a removed patient, answers "Este link expirou" and nothing else', function (): void {
    $token = ($this->tokenOf)(($this->issue)());
    ($this->as)($this->maria);
    $this->deleteJson("/api/v1/patients/{$this->mariana->value}")->assertNoContent();
    ($this->guest)();

    foreach (['curto', str_repeat('a', 43), str_repeat('#', 43), '', $token] as $attempt) {
        expect(($this->expired)(($this->inspect)($attempt))->json())->not->toHaveKey('data');
    }
    ($this->expired)($this->postJson('/api/v1/anamnesis-link/inspect', []));
    ($this->expired)(($this->submit)($token));
});

test('RN-PRO-018: the link goes by e-mail to the patient\'s address, with the first name and no health data; without an e-mail it is refused', function (): void {
    ($this->issue)(['send_email' => true])->assertUnprocessable()->assertJsonPath('violations.0.code', 'ANAMNESIS_LINK_EMAIL_MISSING')->assertJsonPath('violations.0.field', 'send_email');
    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.anamnesis_links')->count()))->toBe(0)
        ->and(($this->mails)())->toBe([]);

    InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['email' => 'mariana.lopes@paciente.example']));
    $response = ($this->issue)(['send_email' => true])->assertCreated()->assertJsonPath('data.emailed_to', 'mariana.lopes@paciente.example');

    $mails = ($this->mails)();
    expect($mails)->toHaveCount(1)
        ->and($mails[0]->getTo()[0]->getAddress())->toBe('mariana.lopes@paciente.example')
        ->and($mails[0]->getTo()[0]->getName())->toBe('Mariana')
        ->and($mails[0]->getSubject())->toBe('Questionário de saúde da Clínica Sorriso')
        ->and($mails[0]->getTextBody())->toContain('Olá, Mariana.')
        ->and($mails[0]->getTextBody())->toContain($response->json('data.url'))
        ->and($mails[0]->getTextBody())->toContain('vale até 23/12/2026 às 09:00');
    expect(json_decode(($this->audits)('clinical.anamnesis_link_issued')->sole()->metadata, true)['emailed'])->toBeTrue();

    ($this->issue)(['send_email' => false])->assertCreated()->assertJsonPath('data.emailed_to', null);
    expect(($this->mails)())->toHaveCount(1);
});

test('RN-NOT-006: when the e-mail of the link does not go out, the link works and the answer says so', function (): void {
    InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['email' => 'mariana.lopes@paciente.example']));
    BrokenMailServer::install();

    ($this->issue)(['send_email' => true])->assertCreated()->assertJsonPath('data.emailed_to', null)->assertJsonPath('data.email_failed', true);

    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.anamnesis_links')->count()))->toBe(1);
});

test('RN-PRO-016: the page of the link takes at most 30 requests a minute from one IP', function (): void {
    ($this->guest)();

    for ($i = 0; $i < 30; $i++) {
        ($this->inspect)('curto')->assertNotFound();
    }

    ($this->inspect)('curto')->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
    ($this->submit)('curto')->assertStatus(429);
});

test('RN-PRO-016: a removed patient gets no link; two open links of one patient cannot be stored, nor a stale change', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Carlos Eduardo Nunes');
    ($this->as)($this->maria);
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();
    ($this->issue)([], $removed)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');

    $outcome = InTenant::run($this->clinic, function (): array {
        $repository = app(AnamnesisLinkRepository::class);
        $issue = fn (): AnamnesisLink => AnamnesisLink::issue(Uuid::generate($this->clock), $this->clinic, $this->mariana, AnamnesisLinkToken::generate(), $this->maria, $this->clock->now(), $this->clock->now()->modify('+72 hours'));
        $codes = [];
        $first = $issue();
        $repository->save($first);

        try {
            $repository->save($issue());
        } catch (DomainException $error) {
            $codes[] = $error->errorCode;
        }

        $stale = $repository->get($first->id());
        $first->revoke($this->maria, $this->clock->now());
        $repository->save($first);
        $stale->use(Uuid::generate($this->clock), $this->clock->now());

        try {
            $repository->save($stale);
        } catch (DomainException $error) {
            $codes[] = $error->errorCode;
        }

        return $codes;
    });

    expect($outcome)->toBe(['VERSION_CONFLICT', 'VERSION_CONFLICT']);
});

test('RN-PRO-016: without clinical.write no link is issued nor revoked', function (): void {
    $id = ($this->issue)()->json('data.id');
    ($this->as)($this->maria);
    $this->putJson("/api/v1/users/{$this->rui->value}/permissions", ['permissions' => ['clinical.view']])->assertNoContent();
    ($this->as)($this->rui);

    ($this->issue)()->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.write');
    $this->postJson("/api/v1/anamnesis-links/{$id}/revoke")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'clinical.write');
    expect(InTenant::run($this->clinic, static fn () => DB::table('clinical.anamnesis_links')->whereNull('revoked_at')->count()))->toBe(1);
});

test('RN-PRO-016: the URL is the app\'s address with /anamnese/{token}, and the page names the patient by the first name', function (): void {
    config(['app.url' => 'https://app.odonto.example/']);

    expect(($this->issue)()->json('data.url'))->toStartWith('https://app.odonto.example/anamnese/')
        ->and(AnamnesisLinkSettings::firstName('  Ana Paula Souza '))->toBe('Ana');
});
