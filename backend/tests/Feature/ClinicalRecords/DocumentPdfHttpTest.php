<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\PrintCertificate;
use OdontoApp\ClinicalRecords\Application\Documents\DocumentPrinter;
use OdontoApp\ClinicalRecords\Application\Documents\PrintedItem;
use OdontoApp\ClinicalRecords\Application\Documents\Signature;
use OdontoApp\ClinicalRecords\Application\Exams\PrintExamRequest;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrintPrescription;
use OdontoApp\ClinicalRecords\Infrastructure\Documents\BladeDocumentSheets;
use OdontoApp\ClinicalRecords\Interfaces\Http\PdfResponse;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\ExamCatalogInput;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\Clinics\LogoInput;
use Tests\Support\Documents\RecordingDocumentRenderer;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The PDF of the certificate, of the prescription and of the exam request (RN-PRO-022, RN-PRO-042,
 * RN-PRO-043 to RN-PRO-046, RN-PRO-049; ADR-0008). The renderer is the fake
 * that keeps the HTML; the Gotenberg itself is tested in
 * tests/Integration/Shared/DocumentRendererTest.php. Today is Thursday,
 * 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular and a
 * Professional (CRO-SP 12345); Rui Almeida is a Professional (CRO-RJ 54321);
 * Joana Lima is at the reception.
 */

mutates(
    PrintCertificate::class,
    PrintExamRequest::class,
    PrintPrescription::class,
    PrintedItem::class,
    DocumentPrinter::class,
    Signature::class,
    BladeDocumentSheets::class,
    PdfResponse::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->renderer = new RecordingDocumentRenderer;
    $this->app->instance(DocumentRenderer::class, $this->renderer);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->certificate = function (array $body = []): string {
        $id = $this->postJson("/api/v1/patients/{$this->mariana->value}/certificates", ['date' => '2026-12-23', ...$body])->assertCreated()->json('data.id');
        $this->clock->advance('PT1M');

        return $id;
    };
    $this->issued = function (array $body = []): string {
        $id = ($this->certificate)($body);
        $this->postJson("/api/v1/certificates/{$id}/issue", ['version' => 1])->assertOk();
        $this->clock->advance('PT1M');

        return $id;
    };
    $this->catalog = ExamCatalogInput::stored($this->clinic, 'Radiografias', [
        'Radiografia panorâmica' => true,
        'Radiografia periapical' => true,
    ])['exams'];
    $this->examRequest = function (array $body = []): string {
        $id = $this->postJson("/api/v1/patients/{$this->mariana->value}/exam-requests", [
            'date' => '2026-12-22',
            'exam_ids' => [$this->catalog['Radiografia periapical']->value, $this->catalog['Radiografia panorâmica']->value],
            ...$body,
        ])->assertCreated()->json('data.id');
        $this->clock->advance('PT1M');

        return $id;
    };
    $this->prescription = function (array $body = [], bool $issue = true): string {
        $id = $this->postJson("/api/v1/patients/{$this->mariana->value}/prescriptions", [
            'items' => [
                ['medication' => 'Ibuprofeno', 'concentration' => '600 mg', 'presentation' => 'Comprimido', 'posology' => "Tomar 1 comprimido a cada 8 horas.\nApós as refeições.", 'use' => 'internal'],
                ['medication' => 'Clorexidina 0,12%', 'presentation' => 'Solução para bochecho', 'posology' => 'Bochechar 15 ml por 1 minuto.', 'use' => 'external'],
                ['medication' => 'Dipirona', 'concentration' => '500 mg', 'use' => 'internal'],
            ],
            ...$body,
        ])->assertCreated()->json('data.id');
        $this->clock->advance('PT1M');

        if ($issue) {
            $this->postJson("/api/v1/prescriptions/{$id}/issue", ['version' => 1])->assertOk();
            $this->clock->advance('PT1M');
        }

        return $id;
    };
    $this->pdf = fn (string $path): TestResponse => $this->get("/api/v1/{$path}/pdf", ['Accept' => 'application/json']);
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->moveClinic = fn () => $this->putJson('/api/v1/clinic', [
        'trade_name' => 'Clínica Sorriso Vivo',
        'commercial_phone' => '(19) 3000-1234',
        'time_zone' => 'America/Sao_Paulo',
        'commercial_address' => ['cep' => '13010-000', 'street' => 'Rua Nova', 'number' => '5', 'complement' => null, 'district' => 'Centro', 'city' => 'Campinas', 'state' => 'SP'],
    ])->assertSuccessful();
    $this->renamePatient = fn (string $name) => InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['name' => $name]));
});

test('RN-PRO-044: an issued certificate prints the clinic, the text, the Professional with the CRO/UF and "{cidade}, {data}"; it opens inline, never cached', function (): void {
    $id = ($this->issued)(['start_time' => '08:30', 'end_time' => '10:00', 'leave_days' => 2]);

    $response = ($this->pdf)("certificates/{$id}")->assertOk();

    expect($response->getContent())->toBe(RecordingDocumentRenderer::PDF)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=atestado-2026-12-24.pdf')
        ->and($response->headers->get('Content-Length'))->toBe((string) strlen(RecordingDocumentRenderer::PDF))
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $html = $this->renderer->lastHtml();
    expect($this->renderer->rendered)->toHaveCount(1)
        ->and($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A5)
        ->and($html)->toStartWith('<!DOCTYPE html>')
        ->toContain('<title>Atestado</title>')
        ->toContain('Clínica Sorriso')
        ->toContain('Avenida Central, 2000 - Jardim Exemplo - São Paulo/SP - CEP 01310-100')
        ->toContain('(11) 3456-7890')
        ->toContain('ATESTADO')
        ->toContain('Atesto, para fins trabalhistas, que Mariana Lopes esteve em meu consultório em 23/12/2026, das 08:30 às 10:00, para tratamento odontológico. O(a) paciente deverá ficar afastado(a) de suas atividades por 2 dias, a partir de 23/12/2026.')
        ->toContain('<span class="name">Maria Teles</span>')
        ->toContain('<span class="license">CRO-SP 12345</span>')
        ->toContain('<footer>São Paulo, 24/12/2026 · documento emitido pelo OdontoApp</footer>')
        ->toContain('--s: 1;')
        ->toContain('min-height: 188mm')
        ->not->toContain('Autorizo a inclusão do CID')
        ->not->toContain('<img');

    $audit = ($this->audits)('clinical.certificate_printed')->sole();
    expect($audit->subject_type)->toBe('clinical.certificate')
        ->and($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
});

test('RN-PRO-049: printing an issued certificate again gives the same paper, even after the clinic and the patient changed', function (): void {
    $id = ($this->issued)();
    ($this->pdf)("certificates/{$id}")->assertOk();
    $first = $this->renderer->lastHtml();

    ($this->moveClinic)();
    ($this->renamePatient)('Mariana Lopes Souza');
    ($this->pdf)("certificates/{$id}")->assertOk();

    expect($this->renderer->lastHtml())->toBe($first)
        ->and($first)->toContain('que Mariana Lopes esteve')
        ->not->toContain('Campinas');
});

test('RN-PRO-045: the A5/A4 paper and the logo are the clinic\'s current ones, for the certificate and the exam request', function (): void {
    $certificate = ($this->issued)();
    $request = ($this->examRequest)();

    $this->putJson('/api/v1/clinic/document-settings', ['paper_size' => 'A4'])->assertSuccessful();
    LogoInput::stored($this->clinic, $this->maria);

    ($this->pdf)("certificates/{$certificate}")->assertOk();
    ($this->pdf)("exam-requests/{$request}")->assertOk();

    $logo = 'src="data:image/png;base64,'.base64_encode(ExamFileInput::png()).'"';
    foreach ($this->renderer->rendered as $rendered) {
        expect($rendered['paper'])->toBe(PaperSize::A4)
            ->and($rendered['html'])->toContain('--s: 1.4142;')
            ->toContain('min-height: 275mm')
            ->toContain('<img class="logo" alt="Logotipo" '.$logo.'>');
    }
});

test('RN-PRO-043: a certificate with an ICD code prints the line where the patient signs the consent', function (): void {
    $id = ($this->issued)(['cid' => 'k08.1', 'cid_consent' => true]);

    ($this->pdf)("certificates/{$id}")->assertOk();

    expect($this->renderer->lastHtml())->toContain('CID: K08.1.')
        ->toContain('Autorizo a inclusão do CID neste atestado.')
        ->toContain('Assinatura do(a) paciente');
});

test('RN-PRO-046: a draft or an annulled certificate does not print; nothing is rendered nor audited', function (): void {
    $draft = ($this->certificate)();
    ($this->pdf)("certificates/{$draft}")->assertUnprocessable()->assertJsonPath('code', 'CERTIFICATE_NOT_ISSUED');

    $issued = ($this->issued)();
    $this->postJson("/api/v1/certificates/{$issued}/annul", ['version' => 2, 'reason' => 'Emitido para o paciente errado.'])->assertOk();
    ($this->pdf)("certificates/{$issued}")->assertUnprocessable()->assertJsonPath('code', 'CERTIFICATE_ANNULLED');

    expect($this->renderer->rendered)->toBe([])
        ->and(($this->audits)('clinical.certificate_printed'))->toHaveCount(0);
});

test('RN-PRO-022: an exam request prints the patient, its day, the exams in the order marked, the note, the requester with the CRO/UF and "{cidade}, {data}"', function (): void {
    $id = ($this->examRequest)(['note' => "Região do 36.\nTrazer a radiografia anterior."]);

    $response = ($this->pdf)("exam-requests/{$id}")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=solicitacao-de-exames-2026-12-22.pdf');

    $html = $this->renderer->lastHtml();
    expect($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A5)
        ->and($html)->toContain('<title>Solicitação de exames</title>')
        ->toContain('SOLICITAÇÃO DE EXAMES')
        ->toContain('<span><b>Paciente:</b> Mariana Lopes</span><span>22/12/2026</span>')
        ->toContain("<li>Radiografia periapical</li>\n<li>Radiografia panorâmica</li>")
        ->toContain("<b>Observação</b><span>Região do 36.\nTrazer a radiografia anterior.</span>")
        ->toContain('<span class="name">Maria Teles</span>')
        ->toContain('<span class="license">CRO-SP 12345</span>')
        ->toContain('<footer>São Paulo, 22/12/2026 · documento emitido pelo OdontoApp</footer>')
        ->toContain('Clínica Sorriso');

    $audit = ($this->audits)('clinical.exam_request_printed')->sole();
    expect($audit->subject_type)->toBe('clinical.exam_request')
        ->and($audit->subject_id)->toBe($id)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
});

test('RN-PRO-022: an exam request prints with the data as they are now: the patient\'s name, the clinic and the requester\'s CRO/UF', function (): void {
    $id = ($this->examRequest)(['requester_id' => $this->rui->value]);

    ($this->moveClinic)();
    ($this->renamePatient)('Mariana Lopes Souza');
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $this->rui->value)->update(['cro_number' => '99999', 'cro_state' => 'MG']));
    ($this->pdf)("exam-requests/{$id}")->assertOk();

    expect($this->renderer->lastHtml())->toContain('<b>Paciente:</b> Mariana Lopes Souza')
        ->toContain('Clínica Sorriso Vivo')
        ->toContain('Rua Nova, 5 - Centro - Campinas/SP - CEP 13010-000')
        ->toContain('(19) 3000-1234')
        ->toContain('<span class="name">Rui Almeida</span>')
        ->toContain('<span class="license">CRO-MG 99999</span>')
        ->toContain('<footer>Campinas, 22/12/2026 · documento emitido pelo OdontoApp</footer>')
        ->not->toContain('<section class="note">');
});

test('CA-PRO-005: an exam request whose requester has no CRO/UF does not print: PROFESSIONAL_LICENSE_REQUIRED', function (): void {
    $id = ($this->examRequest)(['requester_id' => $this->rui->value]);
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $this->rui->value)->update(['cro_number' => null, 'cro_state' => null]));

    ($this->pdf)("exam-requests/{$id}")->assertUnprocessable()->assertJsonPath('code', 'PROFESSIONAL_LICENSE_REQUIRED');

    expect($this->renderer->rendered)->toBe([])
        ->and(($this->audits)('clinical.exam_request_printed'))->toHaveCount(0);
});

test('RN-PRO-022: an annulled exam request does not print', function (): void {
    $id = ($this->examRequest)();
    ExamRequestInput::withResults($this->clinic, new Uuid($id));
    $this->postJson("/api/v1/exam-requests/{$id}/annul", ['version' => 1, 'reason' => 'Paciente errado.'])->assertOk();

    ($this->pdf)("exam-requests/{$id}")->assertUnprocessable()->assertJsonPath('code', 'EXAM_REQUEST_ANNULLED');

    expect($this->renderer->rendered)->toBe([]);
});

test('RN-GER-009: printing needs clinical.view, not clinical.documents; without it nothing is rendered nor audited', function (): void {
    $certificate = ($this->issued)();
    $request = ($this->examRequest)();

    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => ['clinical.view']])->assertNoContent();
    ($this->as)($this->joana);
    ($this->pdf)("certificates/{$certificate}")->assertOk();
    ($this->pdf)("exam-requests/{$request}")->assertOk();

    ($this->as)($this->maria);
    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => ['clinical.documents']])->assertNoContent();
    ($this->as)($this->joana);
    ($this->pdf)("certificates/{$certificate}")->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    ($this->pdf)("exam-requests/{$request}")->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

    expect($this->renderer->rendered)->toHaveCount(2)
        ->and(($this->audits)('clinical.certificate_printed'))->toHaveCount(1)
        ->and(($this->audits)('clinical.exam_request_printed'))->toHaveCount(1);
});

test('RN-PRO-046: the documents of a removed patient are not found', function (): void {
    $certificate = ($this->issued)();
    $request = ($this->examRequest)();
    $this->deleteJson("/api/v1/patients/{$this->mariana->value}")->assertNoContent();

    ($this->pdf)("certificates/{$certificate}")->assertNotFound()->assertJsonPath('code', 'CERTIFICATE_NOT_FOUND');
    ($this->pdf)("exam-requests/{$request}")->assertNotFound()->assertJsonPath('code', 'EXAM_REQUEST_NOT_FOUND');
});

test('ADR-0008: every text is escaped in the HTML and nothing loads from outside', function (): void {
    $id = ($this->examRequest)(['note' => '<img src="https://exemplo.com/x.png"> & <script>alert(1)</script>']);

    ($this->pdf)("exam-requests/{$id}")->assertOk();

    expect($this->renderer->lastHtml())->toContain('&lt;img src=&quot;https://exemplo.com/x.png&quot;&gt; &amp; &lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script')
        ->not->toContain('<link')
        ->not->toContain('src="http')
        ->not->toContain('url(');
});

test('RN-PRO-044: the stored exam request of a fixture prints too (one exam, no note)', function (): void {
    $id = ExamRequestInput::stored($this->clinic, $this->mariana, $this->maria);

    ($this->pdf)("exam-requests/{$id->value}")->assertOk();

    expect($this->renderer->lastHtml())->toContain('<li>Radiografia panorâmica</li>')
        ->toContain('<footer>São Paulo, 24/12/2026 · documento emitido pelo OdontoApp</footer>');
});

test('RN-PRO-042: an issued prescription prints internal and external use in sections of their own, each numbered, with the guidance (CA-PRO-004)', function (): void {
    $id = ($this->prescription)(['guidance' => "Evitar alimentos quentes.\nRetornar em 7 dias."]);

    $response = ($this->pdf)("prescriptions/{$id}")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=receita-2026-12-24.pdf');

    $html = $this->renderer->lastHtml();
    expect($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A5)
        ->and($html)->toContain('<title>Receita</title>')
        ->toContain('<h1>RECEITA</h1>')
        ->toContain('<span><b>Paciente:</b> Mariana Lopes</span><span>24/12/2026</span>')
        ->toContain("<h2>Uso interno</h2>\n<div class=\"item\"><span><b>1.</b> Ibuprofeno 600 mg, Comprimido</span><span class=\"posology\">Tomar 1 comprimido a cada 8 horas.\nApós as refeições.</span></div>\n<div class=\"item\"><span><b>2.</b> Dipirona 500 mg</span></div>")
        ->toContain("<h2>Uso externo</h2>\n<div class=\"item\"><span><b>1.</b> Clorexidina 0,12%, Solução para bochecho</span><span class=\"posology\">Bochechar 15 ml por 1 minuto.</span></div>")
        ->toContain("<b>Orientações</b><span>Evitar alimentos quentes.\nRetornar em 7 dias.</span>")
        ->toContain('<span class="name">Maria Teles</span>')
        ->toContain('<span class="license">CRO-SP 12345</span>')
        ->toContain('<footer>São Paulo, 24/12/2026 · documento emitido pelo OdontoApp</footer>')
        ->and(strpos($html, 'Uso interno'))->toBeLessThan(strpos($html, 'Uso externo'));

    $audit = ($this->audits)('clinical.prescription_printed')->sole();
    expect($audit->subject_type)->toBe('clinical.prescription')
        ->and($audit->subject_id)->toBe($id)
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value]);
});

test('RN-PRO-042: a prescription of one use prints only that section, and without guidance no guidance block', function (): void {
    $id = ($this->prescription)(['items' => [['medication' => 'Clorexidina 0,12%', 'use' => 'external']]]);

    ($this->pdf)("prescriptions/{$id}")->assertOk();

    expect($this->renderer->lastHtml())->toContain('<h2>Uso externo</h2>')
        ->toContain('<span><b>1.</b> Clorexidina 0,12%</span></div>')
        ->not->toContain('Uso interno')
        ->not->toContain('Orientações');
});

test('RN-PRO-049: printing an issued prescription again gives the same paper, even after the clinic, the patient and the Professional changed', function (): void {
    $id = ($this->prescription)();
    ($this->pdf)("prescriptions/{$id}")->assertOk();
    $first = $this->renderer->lastHtml();

    ($this->moveClinic)();
    ($this->renamePatient)('Mariana Lopes Souza');
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $this->maria->value)->update(['cro_number' => '99999', 'cro_state' => 'MG']));
    ($this->pdf)("prescriptions/{$id}")->assertOk();

    expect($this->renderer->lastHtml())->toBe($first)
        ->and($first)->toContain('<b>Paciente:</b> Mariana Lopes</span>')
        ->not->toContain('Campinas');
});

test('RN-PRO-045: the prescription follows the clinic\'s current A5/A4 paper and logo', function (): void {
    $id = ($this->prescription)();
    $this->putJson('/api/v1/clinic/document-settings', ['paper_size' => 'A4'])->assertSuccessful();
    LogoInput::stored($this->clinic, $this->maria);

    ($this->pdf)("prescriptions/{$id}")->assertOk();

    expect($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A4)
        ->and($this->renderer->lastHtml())->toContain('--s: 1.4142;')
        ->toContain('<img class="logo" alt="Logotipo" src="data:image/png;base64,');
});

test('RN-PRO-046: a draft or an annulled prescription does not print; nothing is rendered nor audited', function (): void {
    $draft = ($this->prescription)([], false);
    ($this->pdf)("prescriptions/{$draft}")->assertUnprocessable()->assertJsonPath('code', 'PRESCRIPTION_NOT_ISSUED')->assertJsonPath('detail', 'A receita ainda é rascunho: emita-a para imprimir.');

    $issued = ($this->prescription)();
    $this->postJson("/api/v1/prescriptions/{$issued}/annul", ['version' => 2, 'reason' => 'Dose errada.'])->assertOk();
    ($this->pdf)("prescriptions/{$issued}")->assertUnprocessable()->assertJsonPath('code', 'PRESCRIPTION_ANNULLED')->assertJsonPath('detail', 'Esta receita foi anulada e não se imprime.');

    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => ['clinical.documents']])->assertNoContent();
    ($this->as)($this->joana);
    $other = ($this->prescription)(['professional_id' => $this->rui->value], false);
    ($this->pdf)("prescriptions/{$other}")->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

    expect($this->renderer->rendered)->toBe([])
        ->and(($this->audits)('clinical.prescription_printed'))->toHaveCount(0);
});

test('RN-PRO-046: the prescription of a removed patient is not found', function (): void {
    $id = ($this->prescription)();
    $this->deleteJson("/api/v1/patients/{$this->mariana->value}")->assertNoContent();

    ($this->pdf)("prescriptions/{$id}")->assertNotFound()->assertJsonPath('code', 'PRESCRIPTION_NOT_FOUND');
});
