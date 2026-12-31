<?php

declare(strict_types=1);

use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ShowInvoices\DownloadFiscalNote;
use OdontoApp\Subscriptions\Application\ShowInvoices\IssueFiscalNoteLink;
use OdontoApp\Subscriptions\Application\ShowInvoices\ListInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresClinicInvoices;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\FiscalNoteContentController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\FiscalNoteLinkController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\InvoicesController;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Storage\InMemoryFileStorage;
use Tests\Support\Subscriptions\InvoiceInput;

/* The invoices and the fiscal notes as the clinic sees them (RN-ASS-057, RN-ASS-062, RN-ASS-063). */

mutates(
    ListInvoices::class, IssueFiscalNoteLink::class, DownloadFiscalNote::class, PostgresClinicInvoices::class,
    InvoicesController::class, FiscalNoteLinkController::class, FiscalNoteContentController::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-05-01 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->app->instance(FileStorage::class, new InMemoryFileStorage);
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->invoice = InvoiceInput::billedToday($this->clinic);
    $this->note = "/api/v1/subscription/invoices/{$this->invoice->invoiceId->value}/fiscal-note";
});

test('RN-ASS-062: the titular sees the invoices, the newest first, with the days overdue', function (): void {
    ($this->as)($this->maria);
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->grantDiscount($this->clinic, $this->invoice->invoiceId, 990, 'Negociação'));
    $list = fn (): array => $this->getJson('/api/v1/subscription/invoices')->assertOk()->json('data');

    expect($list())->toBe([[
        'invoice_id' => $this->invoice->invoiceId->value,
        'number' => $this->invoice->number,
        'plan_name' => 'Essencial',
        'period_starts_on' => '2027-05-01',
        'period_ends_on' => '2027-05-31',
        'amount_cents' => 19000,
        'issued_on' => '2027-05-01',
        'due_on' => '2027-05-06',
        'state' => 'open',
        'days_overdue' => 0,
        'paid_on' => null,
        'fiscal_note' => null,
    ]]);

    // 07/05, 00h30 in São Paulo.
    $this->clock->setTo('2027-05-07 00:30:00');
    expect([$list()[0]['state'], $list()[0]['days_overdue']])->toBe(['in_grace', 1]);
    $this->clock->setTo('2027-05-17 00:30:00');
    expect([$list()[0]['state'], $list()[0]['days_overdue']])->toBe(['delinquent', 11]);

    InvoiceInput::pay(InvoiceInput::last($this->clinic), '2027-05-16');
    InvoiceInput::withFiscalNote($this->invoice, '2027-05-17');
    $this->clock->setTo('2027-06-01 09:00:00');
    InvoiceInput::issueDue();

    expect(array_column($list(), 'period_starts_on'))->toBe(['2027-06-01', '2027-05-01'])
        ->and($list()[1])->toMatchArray(['state' => 'paid', 'days_overdue' => 0, 'paid_on' => '2027-05-16', 'fiscal_note' => ['number' => '2027001', 'issued_on' => '2027-05-17', 'files' => ['pdf', 'xml']]]);
});

test('RN-ASS-057: the titular downloads the PDF and the XML of the note by a 5-minute link', function (string $kind, string $bytes, string $type): void {
    InvoiceInput::withFiscalNote($this->invoice, '2027-05-01');
    ($this->as)($this->maria);
    $link = $this->getJson("{$this->note}/{$kind}/link")->assertOk()->json('data');
    $response = $this->get($link['url'])->assertOk();

    expect($link['expires_at'])->toBe('2027-05-01T09:05:00-03:00')
        ->and($response->streamedContent())->toBe($bytes)
        ->and($response->headers->get('Content-Type'))->toStartWith($type)
        ->and($response->headers->get('Content-Disposition'))->toBe("attachment; filename=nota-fiscal-2027001.{$kind}")
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $this->clock->advance('PT5M1S');
    $this->getJson($link['url'])->assertForbidden()->assertJsonPath('code', 'FISCAL_NOTE_LINK_INVALID');
})->with([
    ['pdf', InvoiceInput::PDF, 'application/pdf'],
    ['xml', InvoiceInput::XML, 'application/xml'],
]);

test('RN-ASS-057: the link is of one file, and the name of the download has no odd character', function (): void {
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->registerFiscalNote($this->clinic, $this->invoice->invoiceId, new FiscalNoteData('12/A "ç"', '2027-05-01', InvoiceInput::file(InvoiceInput::PDF))));
    ($this->as)($this->maria);
    $url = $this->getJson("{$this->note}/pdf/link")->json('data.url');

    expect($this->get($url)->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="?nota-fiscal-12_A_[A-Za-z0-9_]+\.pdf"?$/');
    $this->getJson(str_replace('/pdf/', '/xml/', $url))->assertForbidden();
    $this->getJson("{$this->note}/pdf/content")->assertForbidden()->assertJsonPath('code', 'FISCAL_NOTE_LINK_INVALID');
    $this->getJson("{$this->note}/pdf/content?expires[]=1&signature[]=x")->assertForbidden();
});

test('RN-ASS-057: without the file there is no link', function (): void {
    ($this->as)($this->maria);

    foreach (['pdf', 'xml', 'exe'] as $kind) {
        $this->getJson("{$this->note}/{$kind}/link")->assertNotFound()->assertJsonPath('code', 'FISCAL_NOTE_NOT_FOUND');
    }

    $this->getJson("{$this->note}/exe/content")->assertNotFound();
    $this->getJson('/api/v1/subscription/invoices/01936a00-0000-7000-8000-0000000000ff/fiscal-note/pdf/link')->assertNotFound();
});

test('RN-ASS-063: another user sees the invoices only with reports.financial', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    ($this->as)($this->maria)->putJson("/api/v1/users/{$joana->value}/permissions", ['permissions' => []])->assertSuccessful();
    ($this->as)($joana)->getJson('/api/v1/subscription/invoices')->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'reports.financial');

    ($this->as)($this->maria)->putJson("/api/v1/users/{$joana->value}/permissions", ['permissions' => ['reports.financial']])->assertSuccessful();
    ($this->as)($joana)->getJson('/api/v1/subscription/invoices')->assertOk()->assertJsonCount(1, 'data');
});
