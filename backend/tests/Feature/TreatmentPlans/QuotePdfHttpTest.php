<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Application\Accounts\PlanAccountsReader;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\Shared\Interfaces\Http\PdfResponse;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteTexts;
use OdontoApp\TreatmentPlans\Application\Plans\PrintQuote;
use OdontoApp\TreatmentPlans\Infrastructure\Documents\BladeQuoteSheets;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\QuotePdfController;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\Clinics\LogoInput;
use Tests\Support\Documents\RecordingDocumentRenderer;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The PDF of a plan (RN-PLA-022, D-088): a draft or refused plan prints as a
 * quote, with the terms typed for the print; an approved plan prints its
 * installments. The renderer is the fake that keeps the HTML. Today is
 * Thursday, 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular and a
 * Professional (CRO-SP 12345); Rui Almeida is a Professional (CRO-RJ 54321);
 * Juliana Prado is at the reception. Mariana Lopes is the patient.
 */

mutates(PrintQuote::class, QuoteTexts::class, BladeQuoteSheets::class, QuotePdfController::class, PdfResponse::class, PlanAccountsReader::class);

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
    $this->juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);

    $particular = CatalogInput::particular($this->clinic);
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $this->limpeza = CatalogInput::procedure($this->clinic, $group, 'Profilaxia e limpeza');
    $this->resina = CatalogInput::procedure($this->clinic, $group, 'Restauração em resina');
    CatalogInput::price($this->clinic, $particular, $this->limpeza, 10000);
    CatalogInput::price($this->clinic, $particular, $this->resina, 15000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->create = fn (array $body = []): array => $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", [
        'items' => [
            ['procedure_id' => $this->limpeza->value],
            ['procedure_id' => $this->resina->value, 'quantity' => 2, 'teeth' => [26, 27], 'faces' => ['O', 'M']],
        ],
        ...$body,
    ])->assertCreated()->json('data');
    $this->pdf = fn (array $plan, string $query = ''): TestResponse => $this->get("/api/v1/treatment-plans/{$plan['id']}/pdf{$query}", ['Accept' => 'application/json']);
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
});

test('RN-PLA-022: a draft prints as a quote: items with tooth and face, values, "À vista" without terms, the validity and the line the patient signs; inline, never cached', function (): void {
    $plan = ($this->create)(['notes' => "Retorno em 6 meses.\nEvitar café."]);

    $response = ($this->pdf)($plan)->assertOk();

    expect($response->getContent())->toBe(RecordingDocumentRenderer::PDF)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=orcamento-2026-001.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    $html = $this->renderer->lastHtml();
    expect($this->renderer->rendered)->toHaveCount(1)
        ->and($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A5)
        ->and($html)->toStartWith('<!DOCTYPE html>')
        ->toContain('<title>Orçamento</title>')
        ->toContain('<span class="clinic-name">Clínica Sorriso</span>')
        ->toContain('Avenida Central, 2000 - Jardim Exemplo - São Paulo/SP - CEP 01310-100')
        ->toContain('<span><b>Paciente:</b> Mariana Lopes</span><span>24/12/2026</span>')
        ->toContain('<h1>ORÇAMENTO Nº 2026-001</h1>')
        ->toContain('<div><b>Responsável:</b> Maria Teles · CRO-SP 12345</div>')
        ->toContain('<td>Profilaxia e limpeza</td><td>—</td><td class="num">1</td><td class="num">R$ 100,00</td><td class="num">R$ 100,00</td>')
        ->toContain('<td>Restauração em resina</td><td>Dentes 26, 27 · faces M, O/I</td><td class="num">2</td><td class="num">R$ 150,00</td><td class="num">R$ 300,00</td>')
        ->toContain('<div><span>Subtotal</span><span>R$ 400,00</span></div>')
        ->toContain('<div class="total"><span>Valor do plano</span><span>R$ 400,00</span></div>')
        ->toContain('<h2>Condições de pagamento propostas</h2>')
        ->toContain('<span>À vista: R$ 400,00</span>')
        ->toContain('<div>Validade: 30 dias, até 23/01/2027.</div>')
        ->toContain("<span class=\"notes\">Retorno em 6 meses.\nEvitar café.</span>")
        ->toContain('<span class="name">Mariana Lopes</span>')
        ->toContain('<span class="detail">Assinatura do(a) paciente</span>')
        ->toContain('<footer>São Paulo, 24/12/2026 · documento emitido pelo OdontoApp</footer>')
        ->not->toContain('Desconto')
        ->not->toContain('<img');

    $audit = ($this->audits)('treatment.plan_printed')->sole();
    expect($audit->subject_type)->toBe('treatment.plan')
        ->and($audit->subject_id)->toBe($plan['id'])
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'status' => 'draft']);
});

test('RN-PLA-022: the terms typed for the print are split as the approval would, the extra cents in the first; nothing is saved', function (): void {
    $plan = ($this->create)(['discount' => ['kind' => 'percent', 'value' => 1000]]);

    ($this->pdf)($plan, '?installments_count=3&first_due_date=2027-01-10&payment_method=credit_card')->assertOk();

    expect($this->renderer->lastHtml())
        ->toContain('<div><span>Desconto (10%)</span><span>- R$ 40,00</span></div>')
        ->toContain('<div class="total"><span>Valor do plano</span><span>R$ 360,00</span></div>')
        ->toContain('<td>1ª</td><td>10/01/2027</td><td>Cartão de crédito</td><td class="num">R$ 120,00</td>')
        ->toContain('<td>2ª</td><td>10/02/2027</td><td>Cartão de crédito</td><td class="num">R$ 120,00</td>')
        ->toContain('<td>3ª</td><td>10/03/2027</td><td>Cartão de crédito</td><td class="num">R$ 120,00</td>')
        ->not->toContain('À vista');

    ($this->pdf)($plan, '?installments_count=7&payment_method=pix')->assertOk();
    expect($this->renderer->lastHtml())->toContain('<td>1ª</td><td>24/12/2026</td><td>PIX</td><td class="num">R$ 51,48</td>')
        ->toContain('<td>7ª</td><td>24/06/2027</td><td>PIX</td><td class="num">R$ 51,42</td>');

    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data'))->toMatchArray(['status' => 'draft', 'version' => $plan['version'], 'approval' => null]);
});

test('RN-PLA-022: broken terms answer every field at once and print nothing', function (): void {
    $plan = ($this->create)();

    $response = ($this->pdf)($plan, '?first_due_date=2027-02-30&payment_method=vale')->assertUnprocessable();

    expect($response->json('code'))->toBe('VALIDATION_FAILED')
        ->and(array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations')))->toEqualCanonicalizing([
            ['PAYMENT_METHOD_INVALID', 'payment_method'],
            ['INSTALLMENT_DUE_DATE_INVALID', 'first_due_date'],
            ['INSTALLMENTS_COUNT_REQUIRED', 'installments_count'],
        ])
        ->and($this->renderer->rendered)->toBe([])
        ->and(($this->audits)('treatment.plan_printed'))->toHaveCount(0);

    ($this->pdf)($plan, '?payment_method=pix')->assertUnprocessable()->assertJsonPath('violations.0.code', 'INSTALLMENTS_COUNT_REQUIRED');
    ($this->pdf)($plan, '?installments_count=3')->assertUnprocessable()->assertJsonPath('violations.0.code', 'PAYMENT_METHOD_REQUIRED');
    expect($this->renderer->rendered)->toBe([]);
});

test('RN-PLA-022: a free plan prints its single proposed installment of R$ 0,00, with no down payment asked', function (): void {
    $plan = ($this->create)(['discount' => ['kind' => 'percent', 'value' => 10000]]);

    ($this->pdf)($plan, '?installments_count=1&payment_method=pix')->assertOk();

    expect($this->renderer->lastHtml())->toContain('<td>1ª</td><td>24/12/2026</td><td>PIX</td><td class="num">R$ 0,00</td>');
});

test('RN-PLA-022: a refused plan still prints as a quote; a discount in R$ has no percent', function (): void {
    $plan = ($this->create)(['discount' => ['kind' => 'amount', 'value' => 2550]]);
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/refusal", ['version' => $plan['version'], 'reason' => 'Achou caro.'])->assertOk();

    ($this->pdf)($plan)->assertOk()->assertHeader('Content-Disposition', 'inline; filename=orcamento-2026-001.pdf');

    expect($this->renderer->lastHtml())->toContain('<h1>ORÇAMENTO Nº 2026-001</h1>')
        ->toContain('<div><span>Desconto</span><span>- R$ 25,50</span></div>')
        ->toContain('<span>À vista: R$ 374,50</span>')
        ->toContain('Validade: 30 dias');
});

test('RN-PLA-022: an approved plan prints its installments as they are, without validity; terms in the query are ignored', function (): void {
    $plan = ($this->create)();
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', 'installments_count' => 3, 'first_due_date' => '2027-01-05'])->assertOk();
    app(OutboxRelay::class)->relay(100);

    ($this->pdf)($plan, '?installments_count=1&payment_method=cash')->assertOk()->assertHeader('Content-Disposition', 'inline; filename=plano-2026-001.pdf');

    expect($this->renderer->lastHtml())->toContain('<title>Plano de tratamento</title>')
        ->toContain('<h1>PLANO DE TRATAMENTO Nº 2026-001</h1>')
        ->toContain('<h2>Condições de pagamento</h2>')
        ->toContain('<td>1ª</td><td>05/01/2027</td><td>PIX</td><td class="num">R$ 133,34</td>')
        ->toContain('<td>3ª</td><td>05/03/2027</td><td>PIX</td><td class="num">R$ 133,33</td>')
        ->not->toContain('Validade')
        ->not->toContain('À vista')
        ->not->toContain('Dinheiro');
    expect(json_decode(($this->audits)('treatment.plan_printed')->sole()->metadata, true)['status'])->toBe('approved');
});

test('RN-PLA-022: an approved plan whose account is not open yet prints the terms of the approval', function (): void {
    $plan = ($this->create)();
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'boleto', 'installments_count' => 4])->assertOk();

    ($this->pdf)($plan)->assertOk();

    expect($this->renderer->lastHtml())->toContain('<span>4 parcelas, Boleto, total de R$ 400,00.</span>');

    $single = ($this->create)();
    $this->postJson("/api/v1/treatment-plans/{$single['id']}/approval", ['version' => $single['version'], 'payment_method' => 'cash', 'installments_count' => 1])->assertOk();
    ($this->pdf)($single)->assertOk();
    expect($this->renderer->lastHtml())->toContain('<span>1 parcela, Dinheiro, total de R$ 400,00.</span>');
});

test('RN-PLA-022: a responsible without CRO prints the name only, never refused (D-088); the region of an item prints by name', function (): void {
    InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $this->rui->value)->update(['cro_number' => null, 'cro_state' => null]));
    $plan = $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", [
        'responsible_id' => $this->rui->value,
        'items' => [
            ['procedure_id' => $this->limpeza->value, 'region' => 'upper_arch'],
            ['procedure_id' => $this->limpeza->value, 'region' => 'sextant_4'],
            ['procedure_id' => $this->resina->value, 'teeth' => [11], 'faces' => ['L']],
        ],
    ])->assertCreated()->json('data');

    ($this->pdf)($plan)->assertOk();

    expect($this->renderer->lastHtml())->toContain('<div><b>Responsável:</b> Rui Almeida</div>')
        ->toContain('<td>Arcada superior</td>')
        ->toContain('<td>Sextante 4</td>')
        ->toContain('<td>Dente 11 · face L/P</td>')
        ->not->toContain('CRO-');
});

test('RN-PRO-045: the quote prints on the clinic\'s current paper, with its logo', function (): void {
    $plan = ($this->create)();
    $this->putJson('/api/v1/clinic/document-settings', ['paper_size' => 'A4'])->assertSuccessful();
    LogoInput::stored($this->clinic, $this->maria);

    ($this->pdf)($plan)->assertOk();

    expect($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A4)
        ->and($this->renderer->lastHtml())->toContain('--s: 1.4142;')
        ->toContain('<img class="logo" alt="Logotipo" src="data:image/png;base64,'.base64_encode(ExamFileInput::png()).'">');
});

test('RN-PLA-005: printing needs plans.view; without it, 403 and nothing is rendered', function (): void {
    $plan = ($this->create)();
    $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), ['plans.view']));
    $this->putJson("/api/v1/users/{$this->juliana->value}/permissions", ['permissions' => $keys])->assertNoContent();

    ($this->as)($this->juliana);
    ($this->pdf)($plan)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

    expect($this->renderer->rendered)->toBe([]);
});

test('RN-PAC-030: the plan of a removed patient or a discarded plan is PLAN_NOT_FOUND', function (): void {
    $plan = ($this->create)();
    $discarded = ($this->create)();
    $this->deleteJson("/api/v1/treatment-plans/{$discarded['id']}", ['version' => $discarded['version']])->assertNoContent();

    ($this->pdf)($discarded)->assertNotFound()->assertJsonPath('code', 'PLAN_NOT_FOUND');

    $this->deleteJson("/api/v1/patients/{$this->mariana->value}")->assertNoContent();
    ($this->pdf)($plan)->assertNotFound()->assertJsonPath('code', 'PLAN_NOT_FOUND');

    expect($this->renderer->rendered)->toBe([]);
});
