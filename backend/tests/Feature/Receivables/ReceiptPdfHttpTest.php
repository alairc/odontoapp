<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Patients\Infrastructure\Persistence\PostgresClinicPatients;
use OdontoApp\Receivables\Application\Receipts\PrintReceipt;
use OdontoApp\Receivables\Infrastructure\Documents\BladeReceiptSheets;
use OdontoApp\Receivables\Interfaces\Http\Controllers\ReceiptPdfController;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Documents\RecordingDocumentRenderer;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The receipt of a payment (RN-FIN-016, D-088). The renderer is the fake
 * that keeps the HTML. Plans are approved on Thursday, 2026-12-24, 09:00 in
 * São Paulo: R$ 300,00 in 3 by PIX. Maria Teles is the titular; Juliana
 * Prado is at the reception. Mariana Lopes is the patient. The account is
 * the company of ClinicInput::company().
 */

mutates(PrintReceipt::class, BladeReceiptSheets::class, ReceiptPdfController::class, PostgresClinicPatients::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->renderer = new RecordingDocumentRenderer;
    $this->app->instance(DocumentRenderer::class, $this->renderer);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);

    $particular = CatalogInput::particular($this->clinic);
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $this->limpeza = CatalogInput::procedure($this->clinic, $group, 'Profilaxia e limpeza');
    CatalogInput::price($this->clinic, $particular, $this->limpeza, 30000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);

    /* An approved plan of R$ 300,00 in 3 by PIX; returns its account. */
    $this->approved = function (): array {
        $plan = $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", ['items' => [['procedure_id' => $this->limpeza->value]]])->assertCreated()->json('data');
        $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', 'installments_count' => 3])->assertOk();
        app(OutboxRelay::class)->relay(100);

        return $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->assertOk()->json('data');
    };
    /* Pays an installment; returns the id of the payment. */
    $this->pay = function (array $account, int $number, array $body = []): string {
        $data = $this->postJson(
            "/api/v1/treatment-plans/{$account['plan_id']}/installments/{$account['installments'][$number - 1]['id']}/payments",
            ['paid_on' => '2026-12-24', 'payment_method' => 'pix', 'amount_cents' => 10000, ...$body],
        )->assertCreated()->json('data');
        $payments = $data['installments'][$number - 1]['payments'];

        return $payments[array_key_last($payments)]['id'];
    };
    $this->receipt = fn (array $account, string $payment): TestResponse => $this->get("/api/v1/treatment-plans/{$account['plan_id']}/payments/{$payment}/receipt", ['Accept' => 'application/json']);
    $this->patient = fn (array $values) => InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update($values));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
});

test('RN-FIN-016: the receipt names the patient, the amount in figures and in words, the plan, the installment, the day and the method; the company signs with its CNPJ', function (): void {
    $account = ($this->approved)();
    $this->clock->advance('P2D');
    $payment = ($this->pay)($account, 2, ['amount_cents' => 5030, 'paid_on' => '2026-12-26', 'payment_method' => 'debit_card']);

    $response = ($this->receipt)($account, $payment)->assertOk();

    expect($response->getContent())->toBe(RecordingDocumentRenderer::PDF)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=recibo-2026-001-parcela-2-2026-12-26.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    expect($this->renderer->rendered)->toHaveCount(1)
        ->and($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A5)
        ->and($this->renderer->lastHtml())->toStartWith('<!DOCTYPE html>')
        ->toContain('<title>Recibo</title>')
        ->toContain('<span class="clinic-name">Clínica Sorriso</span>')
        ->toContain('<h1>RECIBO</h1>')
        ->toContain('<span class="amount">R$ 50,30</span>')
        ->toContain('<p class="text">Recebemos de Mariana Lopes, CPF não informado, a quantia de R$ 50,30 (cinquenta reais e trinta centavos), referente ao plano de tratamento nº 2026-001, parcela 2 de 3, paga em 26/12/2026 por Cartão de débito.</p>')
        ->toContain('<span class="name">Clínica Sorriso</span>')
        ->toContain('<span class="detail">Clínica Sorriso Exemplo Ltda. · CNPJ 11.222.333/0001-81</span>')
        ->toContain('<footer>São Paulo, 26/12/2026 · documento emitido pelo OdontoApp</footer>')
        ->not->toContain('Responsável legal')
        ->not->toContain('CRO-');

    $audit = ($this->audits)('receivables.receipt_printed')->sole();
    expect($audit->subject_type)->toBe('receivables.payment')
        ->and($audit->subject_id)->toBe($payment)
        ->and($audit->actor_id)->toBe($this->maria->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['plan_id' => $account['plan_id'], 'patient_id' => $this->mariana->value]);
});

test('RN-FIN-016: the patient\'s CPF comes formatted; the patient\'s name is the current one', function (): void {
    $account = ($this->approved)();
    $payment = ($this->pay)($account, 1);
    ($this->patient)(['cpf' => '39053344705', 'name' => 'Mariana Lopes Souza']);

    ($this->receipt)($account, $payment)->assertOk();

    expect($this->renderer->lastHtml())->toContain('Recebemos de Mariana Lopes Souza, CPF 390.533.447-05, a quantia de R$ 100,00 (cem reais), referente ao plano de tratamento nº 2026-001, parcela 1 de 3, paga em 24/12/2026 por PIX.');
});

test('RN-FIN-016: for a minor, the receipt also names the legal guardian on record, who declares the expense (D-088)', function (): void {
    $account = ($this->approved)();
    $payment = ($this->pay)($account, 1);
    ($this->patient)(['birth_date' => '2015-03-10', 'guardian_name' => 'Juliana Prado', 'guardian_cpf' => '11144477735']);

    ($this->receipt)($account, $payment)->assertOk();
    expect($this->renderer->lastHtml())->toContain('<p class="text">Paciente menor de idade. Responsável legal: Juliana Prado, CPF 111.444.777-35.</p>');

    ($this->patient)(['guardian_cpf' => null]);
    ($this->receipt)($account, $payment)->assertOk();
    expect($this->renderer->lastHtml())->toContain('Responsável legal: Juliana Prado, CPF não informado.');

    ($this->patient)(['guardian_name' => null]);
    ($this->receipt)($account, $payment)->assertOk();
    expect($this->renderer->lastHtml())->not->toContain('Responsável legal');
});

test('RN-FIN-016: an adult\'s receipt never names a guardian, even with one left on record', function (): void {
    $account = ($this->approved)();
    $payment = ($this->pay)($account, 1);
    ($this->patient)(['birth_date' => '2008-12-24', 'guardian_name' => 'Juliana Prado', 'guardian_cpf' => '11144477735']);

    ($this->receipt)($account, $payment)->assertOk();

    expect($this->renderer->lastHtml())->not->toContain('Responsável legal')
        ->not->toContain('111.444.777-35');
});

test('RN-FIN-016: a reversed payment has no receipt: PAYMENT_REVERSED, nothing rendered', function (): void {
    $account = ($this->approved)();
    $payment = ($this->pay)($account, 1);
    $this->postJson("/api/v1/treatment-plans/{$account['plan_id']}/payments/{$payment}/reversal", ['reason' => 'Lançado em duplicidade.'])->assertOk();

    ($this->receipt)($account, $payment)->assertUnprocessable()
        ->assertJsonPath('code', 'PAYMENT_REVERSED')
        ->assertJsonPath('detail', 'Pagamento estornado não tem recibo.');

    expect($this->renderer->rendered)->toBe([])
        ->and(($this->audits)('receivables.receipt_printed'))->toHaveCount(0);
});

test('RN-FIN-016: a payment of another plan is PAYMENT_NOT_FOUND', function (): void {
    $first = ($this->approved)();
    $second = ($this->approved)();
    $payment = ($this->pay)($first, 1);

    ($this->receipt)($second, $payment)->assertNotFound()->assertJsonPath('code', 'PAYMENT_NOT_FOUND');
    ($this->receipt)($first, Uuid::generate($this->clock)->value)->assertNotFound()->assertJsonPath('code', 'PAYMENT_NOT_FOUND');
});

test('RN-FIN-016: printing needs plans.view, not payments.manage', function (): void {
    $account = ($this->approved)();
    $payment = ($this->pay)($account, 1);
    $catalog = app(PermissionCatalog::class)->keys();

    $this->putJson("/api/v1/users/{$this->juliana->value}/permissions", ['permissions' => array_values(array_diff($catalog, ['payments.manage']))])->assertNoContent();
    ($this->as)($this->juliana);
    ($this->receipt)($account, $payment)->assertOk();

    ($this->as)($this->maria);
    $this->putJson("/api/v1/users/{$this->juliana->value}/permissions", ['permissions' => array_values(array_diff($catalog, ['plans.view']))])->assertNoContent();
    ($this->as)($this->juliana);
    ($this->receipt)($account, $payment)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

    expect($this->renderer->rendered)->toHaveCount(1);
});

test('RN-PAC-030: once the patient is removed, the receipt of a payment is not found', function (): void {
    $account = ($this->approved)();
    $payment = ($this->pay)($account, 1);
    ($this->pay)($account, 2);
    ($this->pay)($account, 3);
    $this->deleteJson("/api/v1/patients/{$this->mariana->value}")->assertNoContent();

    ($this->receipt)($account, $payment)->assertNotFound()->assertJsonPath('code', 'PLAN_INSTALLMENTS_NOT_FOUND');

    expect($this->renderer->rendered)->toBe([]);
});
