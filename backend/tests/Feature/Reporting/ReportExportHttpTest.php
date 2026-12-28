<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Reporting\Application\Export\ReportExporter;
use OdontoApp\Reporting\Application\Export\ReportTexts;
use OdontoApp\Reporting\Application\Financial\ExportOverdueReport;
use OdontoApp\Reporting\Application\Financial\ExportPaymentsReport;
use OdontoApp\Reporting\Application\Patients\ExportAttendedPatients;
use OdontoApp\Reporting\Application\Patients\ExportBirthdays;
use OdontoApp\Reporting\Application\Patients\ExportPatientsToReturn;
use OdontoApp\Reporting\Application\Reports\ReportPage;
use OdontoApp\Reporting\Interfaces\Http\ReportFileResponse;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Documents\RecordingDocumentRenderer;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Reporting\FinancialScenario;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The reports as PDF and CSV (RN-REL-010 to RN-REL-012, R-4) of Clínica
 * Sorriso Vivo on Sunday, 2026-12-27, 10:00 in São Paulo. Maria Teles is the
 * titular and a Professional, Rui Almeida a Professional, Joana Lima a
 * Collaborator; the plans are the FinancialScenario's.
 */

mutates(
    ReportExporter::class,
    ReportTexts::class,
    ReportPage::class,
    ExportOverdueReport::class,
    ExportPaymentsReport::class,
    ExportBirthdays::class,
    ExportPatientsToReturn::class,
    ExportAttendedPatients::class,
    ReportFileResponse::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-27 10:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->renderer = new RecordingDocumentRenderer;
    $this->app->instance(DocumentRenderer::class, $this->renderer);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->export = fn (string $report, array $query = []): TestResponse => $this->getJson("/api/v1/reports/{$report}/export?".http_build_query(['format' => 'csv', ...$query]));
    $this->rows = static fn (TestResponse $response): array => array_map(
        static fn (string $line): array => str_getcsv($line, ';', '"', ''),
        explode("\r\n", rtrim(substr((string) $response->assertOk()->getContent(), 3), "\r\n")),
    );
    $this->update = fn (Uuid $patient, array $columns) => InTenant::run($this->clinic, static fn () => DB::table('patients.patients')->where('patient_id', $patient->value)->update($columns));
    $this->audited = fn (): array => InTenant::run($this->clinic, static fn (): array => DB::table('shared.audit_log')
        ->where('action', 'reporting.report_generated')->pluck('metadata')->map(static fn (string $metadata): array => json_decode($metadata, true))->all());
    $this->without = function (Uuid $user, string $key): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), [$key]));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };
    $this->attended = function (Uuid $professional, Uuid $patient, string $date): void {
        $id = AppointmentInput::storedTreatment($this->clinic, $professional, $patient, $this->maria, $date, '09:00', '09:30');
        InTenant::run($this->clinic, static fn () => DB::table('scheduling.appointments')->where('appointment_id', $id->value)->update(['status' => 'attended']));
    };
    $this->finance = function (): array {
        $this->mariana = AppointmentInput::patient($this->clinic);
        $this->juliana = AppointmentInput::patient($this->clinic, 'Juliana Prado');
        $plans = FinancialScenario::run($this, $this->clock, $this->clinic, $this->maria, $this->rui, $this->mariana, $this->juliana);
        ($this->update)($this->mariana, ['cpf' => '52998224725', 'mobile' => '11987654321']);

        return $plans;
    };
});

test('RN-REL-012: the overdue report in CSV, with a line per plan, the CPF masked and the installments in the last column (RN-REL-011, RN-REL-020)', function (): void {
    ($this->finance)();
    $response = ($this->export)('overdue', ['responsible' => 'all']);
    $rows = ($this->rows)($response);

    expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=inadimplentes-2026-12-27.csv')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and((int) $response->headers->get('Content-Length'))->toBe(strlen((string) $response->getContent()))
        ->and($rows[0])->toBe(['Paciente', 'CPF', 'Celular', 'Plano', 'Responsável', 'Tabela', 'Dias de atraso', 'Vencido', 'Parcelas em atraso'])
        ->and($rows)->toHaveCount(3)
        ->and($rows[1][1])->toContain('*')->not->toContain('529')
        ->and([...array_slice($rows[1], 0, 1), ...array_slice($rows[1], 2)])->toBe(['Mariana Lopes', '(11) 98765-4321', '2026-001', 'Maria Teles', 'Particular', '30', '40,00', 'Parcela 1, venceu em 27/11/2026 (30 dias): R$ 40,00, PIX'])
        ->and($rows[2][3])->toBe('2026-003');
});

test('RN-REL-010: the PDF is A4 with the clinic, the title, who generated it, when and the filters, and the patient\'s subtotal once', function (): void {
    ($this->finance)();
    $table = InTenant::run($this->clinic, static fn (): string => (string) app(PriceTables::class)->particularId());
    $response = ($this->export)('overdue', ['format' => 'pdf', 'responsible' => 'all', 'price_table_id' => $table, 'from' => '2026-11-01'])->assertOk();
    $html = $this->renderer->lastHtml();

    expect($response->getContent())->toBe(RecordingDocumentRenderer::PDF)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=inadimplentes-2026-12-27.pdf')
        ->and($this->renderer->rendered)->toHaveCount(1)
        ->and($this->renderer->rendered[0]['paper'])->toBe(PaperSize::A4)
        ->and($this->renderer->rendered[0]['orientation'])->toBe(PageOrientation::Portrait)
        ->and($html)->toContain('Clínica Sorriso')
        ->toContain('<h1>Inadimplentes</h1>')
        ->toContain('Gerado por Maria Teles em 27/12/2026 às 10:00')
        ->toContain('<b>Responsável:</b> Clínica inteira')
        ->toContain('<b>Tabela:</b> Particular')
        ->toContain('<b>Vencimento:</b> desde 01/11/2026')
        ->toContain('<span class="muted">Total em atraso</span><b>R$ 190,00</b>')
        ->toContain('<span class="muted">Parcelas</span><b>2</b>')
        ->toContain('<span class="muted">Planos</span><b>2</b>')
        ->toContain('<span class="muted">Pacientes</span><b>1</b>')
        ->toContain('Parcela 1, venceu em 20/12/2026 (7 dias): R$ 150,00, PIX')
        ->toContain('<th class="num">Vencido</th>')
        ->not->toContain('52998224725')->not->toContain('529.982.247-25')
        ->and(substr_count($html, 'Total de Mariana Lopes: R$ 190,00'))->toBe(1);
});

test('RN-REL-010: landscape is asked for, and each patient closes with their own subtotal', function (): void {
    ($this->finance)();
    $this->clock->setTo('2027-01-10 10:00:00');
    ($this->export)('overdue', ['format' => 'pdf', 'orientation' => 'landscape', 'responsible' => 'all'])->assertOk();

    expect($this->renderer->rendered[0]['orientation'])->toBe(PageOrientation::Landscape)
        ->and($this->renderer->lastHtml())->toContain('Total de Mariana Lopes: R$ 290,00')->toContain('Total de Juliana Prado: R$ 75,00')
        ->toContain('<b>Vencimento:</b> Qualquer data')->toContain('<b>Tabela:</b> Todas');

    ($this->export)('overdue', ['format' => 'pdf', 'responsible' => 'all', 'to' => '2026-11-30'])->assertOk();
    expect($this->renderer->lastHtml())->toContain('<b>Vencimento:</b> até 30/11/2026');
});

test('RN-REL-024: the payments in PDF bring the sums and what was given back apart; the CSV only the payments', function (): void {
    ($this->finance)();
    $query = ['from' => '2026-12-01', 'to' => '2026-12-31', 'responsible' => 'all'];
    $screen = $this->getJson('/api/v1/reports/payments?'.http_build_query($query))->json();
    $this->deleteJson("/api/v1/patients/{$this->mariana->value}");
    InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['removed_at' => '2026-12-27 12:00:00+00']));
    ($this->export)('payments', ['format' => 'pdf', ...$query])->assertOk();
    $html = $this->renderer->lastHtml();
    $rows = ($this->rows)(($this->export)('payments', $query));

    expect($screen['totals']['payments'])->toBe(3)
        ->and($html)->toContain('<h1>Recebimentos por período</h1>')
        ->toContain('<b>Pagamento:</b> 01/12/2026 a 31/12/2026')->toContain('<b>Forma:</b> Todas')->toContain('<b>Responsável:</b> Clínica inteira')
        ->toContain('<span class="muted">Total recebido</span><b>R$ 330,00</b>')
        ->toContain('<span class="muted">Pagamentos</span><b>3</b>')
        ->toContain('<span class="muted">Devolvido no período</span><b>R$ 100,00</b>')
        ->toContain('<h2>Por forma</h2>')->toContain('<td>PIX</td><td class="num">R$ 330,00 (3 pagamentos)</td>')
        ->toContain('<h2>Por responsável</h2>')->toContain('<td>Maria Teles</td><td class="num">R$ 320,00 (2 pagamentos)</td>')->toContain('<td>Rui Almeida</td><td class="num">R$ 10,00 (1 pagamento)</td>')
        ->toContain('O devolvido não é descontado do recebido.')
        ->and($rows)->toBe([
            ['Data', 'Paciente', 'Plano', 'Parcela', 'Forma', 'Responsável', 'Valor'],
            ['01/12/2026', 'Paciente removido', '2026-001', '1', 'PIX', 'Maria Teles', '20,00'],
            ['15/12/2026', 'Juliana Prado', '2026-005', '1', 'PIX', 'Maria Teles', '300,00'],
            ['27/12/2026', 'Juliana Prado', '2026-004', '2', 'PIX', 'Rui Almeida', '10,00'],
        ]);

    ($this->export)('payments', ['format' => 'pdf', ...$query, 'payment_method' => 'cash', 'responsible' => $this->rui->value])->assertOk();
    expect($this->renderer->lastHtml())->toContain('<b>Forma:</b> Dinheiro')->toContain('<b>Responsável:</b> Rui Almeida')->toContain('Nada encontrado com esses filtros.')->not->toContain('<h2>Por forma</h2>');
});

test('RN-REL-021: the birthdays, with the insurance, the reference dentist and the guardian of a minor', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Convênio Sorriso');
    ($this->update)(AppointmentInput::patient($this->clinic, 'Mariana Lopes'), ['birth_date' => '1990-12-20', 'cpf' => '52998224725', 'mobile' => '11987654321', 'price_table_id' => $table->value, 'reference_dentist_id' => $this->rui->value]);
    ($this->update)(AppointmentInput::patient($this->clinic, 'Bento Prado'), ['birth_date' => '2010-12-28', 'guardian_name' => 'Juliana Prado']);
    $query = ['from' => '2026-12-01', 'to' => '2026-12-31'];
    $response = ($this->export)('birthdays', $query);

    expect(($this->rows)($response))->toBe([
        ['Aniversário', 'Paciente', 'Completa', 'Celular', 'Convênio', 'Dentista de referência', 'Responsável legal'],
        ['20/12/2026', 'Mariana Lopes', '36', '(11) 98765-4321', 'Convênio Sorriso', 'Rui Almeida', ''],
        ['28/12/2026', 'Bento Prado', '16', '', 'Particular', '', 'Juliana Prado'],
    ])->and($response->headers->get('Content-Disposition'))->toContain('aniversariantes-2026-12-27.csv')
        ->and($response->getContent())->not->toContain('529');

    foreach ([[[], 'Todos', 'Todos', '2'], [['insurance' => 'particular'], 'Particular', 'Todos', '1'], [['insurance' => $table->value, 'professional_id' => $this->rui->value], 'Convênio Sorriso', 'Rui Almeida', '1']] as [$filter, $insurance, $dentist, $count]) {
        ($this->export)('birthdays', ['format' => 'pdf', ...$query, ...$filter])->assertOk();
        expect($this->renderer->lastHtml())->toContain('<b>Aniversário:</b> 01/12/2026 a 31/12/2026')->toContain("<b>Convênio:</b> {$insurance}")
            ->toContain("<b>Dentista de referência:</b> {$dentist}")->toContain("<span class=\"muted\">Aniversariantes</span><b>{$count}</b>");
    }

    expect($this->renderer->lastHtml())->toContain('<td class="num">36</td>')->toContain('>—</td>');
});

test('RN-REL-022: the patients to call back, with how long ago', function (): void {
    ($this->attended)($this->rui, AppointmentInput::patient($this->clinic, 'Mariana Lopes'), '2026-06-27');
    $response = ($this->export)('patients-to-return');

    expect(($this->rows)($response))->toBe([['Paciente', 'Celular', 'Profissional', 'Último atendimento'], ['Mariana Lopes', '', 'Rui Almeida', '27/06/2026']])
        ->and($response->headers->get('Content-Disposition'))->toContain('pacientes-para-retorno-2026-12-27.csv');

    ($this->export)('patients-to-return', ['format' => 'pdf'])->assertOk();
    expect($this->renderer->lastHtml())->toContain('há 6 meses ou mais, sem nada marcado')->toContain('<b>Profissional:</b> Todos')->toContain('<span class="muted">Pacientes</span><b>1</b>');
    ($this->export)('patients-to-return', ['format' => 'pdf', 'months' => 1, 'professional_id' => $this->rui->value])->assertOk();
    expect($this->renderer->lastHtml())->toContain('há 1 mês ou mais, sem nada marcado')->toContain('<b>Profissional:</b> Rui Almeida');
});

test('RN-REL-023: the patients attended, with the items performed only for who has plans.view', function (): void {
    ($this->finance)();
    $plan = $this->getJson("/api/v1/patients/{$this->mariana->value}/treatment-plans")->json('data.0');
    ($this->attended)($this->maria, $this->mariana, '2026-12-10');
    ($this->attended)($this->rui, $this->juliana, '2026-12-11');
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/items/{$plan['items'][0]['id']}/executions", ['version' => $plan['version'], 'performed_on' => '2026-12-10', 'professional_id' => $this->maria->value])->assertSuccessful();
    $query = ['from' => '2026-12-01', 'to' => '2026-12-31'];
    $rows = ($this->rows)(($this->export)('attended-patients', $query));

    expect($rows[0])->toBe(['Paciente', 'Celular', 'Profissional', 'Atendimentos', 'Último atendimento', 'Itens realizados'])
        ->and($rows)->toContain(['Mariana Lopes', '(11) 98765-4321', 'Maria Teles', '1', '10/12/2026', "1 × Clareamento (plano {$plan['number']})"])
        ->toContain(['Juliana Prado', '', 'Rui Almeida', '1', '11/12/2026', '']);

    ($this->export)('attended-patients', ['format' => 'pdf', ...$query])->assertOk();
    expect($this->renderer->lastHtml())->toContain('<b>Atendimento:</b> 01/12/2026 a 31/12/2026')->toContain('<b>Profissional:</b> Todos')->toContain('1 × Clareamento')
        ->toContain('<span class="muted">Pacientes</span><b>2</b>')->toContain('<span class="muted">Atendimentos</span><b>2</b>');

    ($this->without)($this->joana, 'plans.view');
    ($this->as)($this->joana);
    $response = ($this->export)('attended-patients', $query);
    expect(($this->rows)($response)[0])->toBe(['Paciente', 'Celular', 'Profissional', 'Atendimentos', 'Último atendimento'])
        ->and($response->getContent())->not->toContain('Clareamento');
});

test('RN-REL-003: without the key a Professional exports only their own numbers, and a Collaborator none', function (): void {
    ($this->finance)();
    ($this->without)($this->rui, 'reports.financial');
    ($this->without)($this->joana, 'reports.financial');
    ($this->as)($this->rui);
    ($this->export)('payments', ['format' => 'pdf', 'from' => '2026-11-01', 'to' => '2026-12-31', 'responsible' => 'all'])->assertOk();
    expect($this->renderer->lastHtml())->toContain('<b>Responsável:</b> Rui Almeida')->not->toContain('Maria Teles');
    ($this->export)('payments', ['from' => '2026-11-01', 'to' => '2026-12-31', 'responsible' => $this->maria->value])->assertForbidden();
    ($this->as)($this->joana);
    ($this->export)('overdue')->assertForbidden();
});

test('RN-REL-025: each file generated is audited with its format, printing apart, and never a name', function (): void {
    ($this->finance)();

    foreach (['csv', 'pdf', 'print'] as $format) {
        ($this->export)('overdue', ['format' => $format, 'responsible' => 'all', 'page' => 7, 'generation' => 'x'])->assertOk();
    }

    expect(($this->audited)())->toEqualCanonicalizing([
        ['report' => 'overdue', 'format' => 'csv', 'rows' => 2],
        ['report' => 'overdue', 'format' => 'pdf', 'rows' => 2],
        ['report' => 'overdue', 'format' => 'print', 'rows' => 2],
    ]);
});

test('RN-REL-025: a PDF that fails is no report generated', function (): void {
    $this->app->instance(DocumentRenderer::class, new class implements DocumentRenderer
    {
        public function render(string $html, PaperSize $paperSize, PageOrientation $orientation = PageOrientation::Portrait): string
        {
            throw DomainException::unavailable('DOCUMENT_RENDERER_UNAVAILABLE', 'Não foi possível gerar o PDF agora. Tente de novo em instantes.');
        }
    });
    ($this->export)('patients-to-return', ['format' => 'pdf'])->assertStatus(503)->assertJsonPath('code', 'DOCUMENT_RENDERER_UNAVAILABLE');

    expect(($this->audited)())->toBe([]);
});

test('RN-REL-010: the PDF holds 1,000 lines and the CSV 10,000; above it the file is refused, never cut', function (): void {
    $fill = fn (int $from, int $to) => InTenant::run($this->clinic, function () use ($from, $to): void {
        $template = (array) DB::table('patients.patients')->first();

        foreach (array_chunk(range($from, $to), 500) as $numbers) {
            DB::table('patients.patients')->insert(array_map(fn (int $n): array => [...$template, 'patient_id' => sprintf('01936a00-0000-7000-8000-%012d', $n)], $numbers));
        }
    });
    ($this->update)(AppointmentInput::patient($this->clinic, 'Mariana Lopes'), ['birth_date' => '1990-12-20']);
    $query = ['from' => '2026-12-01', 'to' => '2026-12-31'];
    $fill(2, 1_000);
    ($this->export)('birthdays', ['format' => 'pdf', ...$query])->assertOk();
    expect(substr_count($this->renderer->lastHtml(), '>Mariana Lopes</td>'))->toBe(1_000);
    $fill(1_001, 1_001);

    foreach (['pdf', 'print'] as $format) {
        ($this->export)('birthdays', ['format' => $format, ...$query])->assertUnprocessable()->assertJsonPath('code', 'REPORT_TOO_LARGE')
            ->assertJsonPath('detail', 'O relatório tem 1.001 linhas, e o PDF vai até 1.000. Filtre mais ou baixe em CSV.');
    }

    $fill(1_002, 10_000);
    expect(($this->rows)(($this->export)('birthdays', $query)))->toHaveCount(10_001);
    $fill(10_001, 10_001);
    ($this->export)('birthdays', $query)->assertUnprocessable()->assertJsonPath('detail', 'O relatório tem 10.001 linhas, e o CSV vai até 10.000. Filtre mais.');
    $this->getJson('/api/v1/reports/birthdays?'.http_build_query($query))->assertOk()->assertJsonPath('meta.pages', 201);
});

test('RN-REL-010: the format is required and, as the orientation, one of the list; the filters keep the rules of the screen', function (): void {
    ($this->export)('overdue', ['format' => 'screen'])->assertUnprocessable()->assertJsonPath('violations.0.field', 'format');
    ($this->export)('overdue', ['format' => null])->assertUnprocessable()->assertJsonPath('violations.0.field', 'format');
    ($this->export)('overdue', ['orientation' => 'upside_down'])->assertUnprocessable()->assertJsonPath('violations.0.field', 'orientation');
    ($this->export)('attended-patients', ['from' => '2025-01-01', 'to' => '2026-12-31'])->assertUnprocessable()->assertJsonPath('violations.0.code', 'PERIOD_TOO_LONG');
});
