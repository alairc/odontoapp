<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ManageInvoices\CancelInvoice;
use OdontoApp\Subscriptions\Application\ManageInvoices\FiscalFiles;
use OdontoApp\Subscriptions\Application\ManageInvoices\GrantDiscount;
use OdontoApp\Subscriptions\Application\ManageInvoices\InvoiceDesk;
use OdontoApp\Subscriptions\Application\ManageInvoices\RecordPayment;
use OdontoApp\Subscriptions\Application\ManageInvoices\RegisterFiscalNote;
use OdontoApp\Subscriptions\Application\ManageInvoices\ReversePayment;
use OdontoApp\Subscriptions\Application\UpdatePaymentInstructions\UpdatePaymentInstructions;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePaymentData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountInvoices;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresInvoiceRepository;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresPaymentInstructionsRepository;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Storage\InMemoryFileStorage;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/*
 * What an operator does with an invoice, on the backoffice role and under RLS
 * (RN-ASS-051 to RN-ASS-057, RN-BKO-029).
 */

mutates(
    RecordPayment::class, GrantDiscount::class, CancelInvoice::class, ReversePayment::class, RegisterFiscalNote::class, FiscalFiles::class, InvoiceDesk::class,
    UpdatePaymentInstructions::class, PostgresAccountInvoices::class, PostgresInvoiceRepository::class, PostgresPaymentInstructionsRepository::class, InvoiceRecord::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->app->instance(FileStorage::class, $this->storage = new InMemoryFileStorage);
    $this->clinic = ClinicInput::register();
    PlanInput::hire($this->clinic);
    $this->clock->setTo('2027-05-01 12:00:00');
    InvoiceInput::issueDue();
    $this->id = InvoiceInput::last($this->clinic)->invoiceId;
    $this->invoice = fn (): InvoiceRecord => InvoiceInput::manage(fn (AccountInvoices $i): ?InvoiceRecord => $i->find($this->id)) ?? throw new RuntimeException('Gone.');
    $this->do = fn (string $method, mixed ...$arguments) => InvoiceInput::manage(fn (AccountInvoices $i) => $i->{$method}($this->clinic, $this->id, ...$arguments));
    $this->code = fn (string $method, mixed ...$arguments): string => Violated::error(fn () => ($this->do)($method, ...$arguments))->errorCode;
    $this->audit = fn (string $action): array => InTenant::run($this->clinic, fn (): array => array_map(
        static fn (object $row): array => [$row->actor_id, json_decode($row->metadata, true)],
        DB::table('shared.audit_log')->where('action', "subscriptions.{$action}")->orderBy('occurred_at')->get()->all(),
    ));
});

test('RN-ASS-053: the operator records the payment of the whole invoice', function (): void {
    ($this->do)('recordPayment', new InvoicePaymentData('2027-04-30', 'bank_transfer', 19990, ' TED do Banco 000 '));
    $invoice = ($this->invoice)();

    expect([$invoice->state, $invoice->paidOn?->format('Y-m-d'), $invoice->paymentMethod, $invoice->paymentNote, $invoice->isUnpaid()])->toBe(['paid', '2027-04-30', 'bank_transfer', 'TED do Banco 000', false])
        ->and(($this->audit)('invoice_paid'))->toEqual([[AsOperator::ID, ['number' => $invoice->number, 'paid_on' => '2027-04-30', 'method' => 'bank_transfer', 'amount_cents' => 19990]]])
        ->and(($this->code)('recordPayment', new InvoicePaymentData('2027-04-30', 'pix', 19990)))->toBe('INVOICE_NOT_OPEN');
});

test('RN-GER-008: every broken field of a payment comes at once', function (): void {
    $fields = Violated::fields(fn () => ($this->do)('recordPayment', new InvoicePaymentData('2027-02-30', 'cheque', null, str_repeat('a', 501))));
    $zero = Violated::fields(fn () => ($this->do)('recordPayment', new InvoicePaymentData('2027-05-01', 'pix', 0)));

    expect($fields)->toBe([['PAYMENT_DATE_INVALID', 'paid_on'], ['PAYMENT_METHOD_REQUIRED', 'method'], ['PAYMENT_AMOUNT_INVALID', 'amount'], ['TEXT_TOO_LONG', 'note']])
        ->and($zero)->toBe([['PAYMENT_AMOUNT_INVALID', 'amount']])
        ->and(($this->code)('recordPayment', new InvoicePaymentData('2027-05-02', 'pix', 19990)))->toBe('PAYMENT_DATE_IN_FUTURE')
        ->and(($this->code)('recordPayment', new InvoicePaymentData('2027-05-01', 'pix', 10000)))->toBe('PAYMENT_AMOUNT_MISMATCH')
        ->and(($this->invoice)()->state)->toBe('open');
});

test('RN-ASS-054: a discount with a reason, and then the payment of what is left', function (): void {
    expect(($this->code)('grantDiscount', 5000, ' '))->toBe('REASON_REQUIRED')
        ->and(($this->code)('grantDiscount', null, 'x'))->toBe('DISCOUNT_INVALID');

    ($this->do)('grantDiscount', 5000, ' Negociação ');
    $invoice = ($this->invoice)();

    expect([$invoice->priceCents, $invoice->discountCents, $invoice->amountCents(), $invoice->discountReason])->toBe([19990, 5000, 14990, 'Negociação'])
        ->and(($this->audit)('invoice_discounted'))->toEqual([[AsOperator::ID, ['number' => $invoice->number, 'discount_cents' => 5000, 'reason' => 'Negociação']]])
        ->and(($this->code)('recordPayment', new InvoicePaymentData('2027-05-01', 'pix', 19990)))->toBe('PAYMENT_AMOUNT_MISMATCH');

    ($this->do)('recordPayment', new InvoicePaymentData('2027-05-01', 'pix', 14990));
    expect(($this->invoice)()->state)->toBe('paid');
});

test('RN-ASS-054: a cancelled invoice stays, with the reason', function (): void {
    expect(($this->code)('cancel', ''))->toBe('REASON_REQUIRED');
    ($this->do)('cancel', 'Cortesia de maio');
    $invoice = ($this->invoice)();

    expect([$invoice->state, $invoice->cancelledOn?->format('Y-m-d'), $invoice->cancellationReason, $invoice->isUnpaid()])->toBe(['cancelled', '2027-05-01', 'Cortesia de maio', false])
        ->and(($this->audit)('invoice_cancelled'))->toEqual([[AsOperator::ID, ['number' => $invoice->number, 'reason' => 'Cortesia de maio']]]);
});

test('RN-ASS-054: estorno depois da carência bloqueia a conta (CA-ASS-021)', function (): void {
    ($this->do)('recordPayment', new InvoicePaymentData('2027-05-01', 'pix', 19990));
    $this->clock->setTo('2027-05-16 12:00:00');
    expect(($this->invoice)()->graceIsOver)->toBeFalse();

    $this->clock->setTo('2027-05-17 12:00:00');
    expect([($this->invoice)()->state, ($this->invoice)()->graceIsOver])->toBe(['paid', true])
        ->and(($this->code)('reversePayment', ' '))->toBe('REASON_REQUIRED');

    ($this->do)('reversePayment', 'Pix devolvido');
    $invoice = ($this->invoice)();
    $reversals = InvoiceInput::manage(fn (AccountInvoices $i): array => $i->reversals($invoice));

    expect([$invoice->state, $invoice->dueOn->format('Y-m-d'), $invoice->paidOn])->toBe(['delinquent', '2027-05-06', null])
        ->and($reversals)->toHaveCount(1)
        ->and([$reversals[0]->paidOn->format('Y-m-d'), $reversals[0]->amountCents, $reversals[0]->reason, $reversals[0]->reversedAt->format('Y-m-d H:i')])->toBe(['2027-05-01', 19990, 'Pix devolvido', '2027-05-17 12:00'])
        ->and(($this->audit)('invoice_payment_reversed'))->toEqual([[AsOperator::ID, ['number' => $invoice->number, 'reason' => 'Pix devolvido']]]);

    // Paid again: the history keeps both.
    ($this->do)('recordPayment', new InvoicePaymentData('2027-05-17', 'pix', 19990));
    expect(($this->invoice)()->state)->toBe('paid')
        ->and(InvoiceInput::manage(fn (AccountInvoices $i): array => $i->reversals($invoice)))->toHaveCount(1);
});

test('RN-ASS-057: the fiscal note is recorded with its files, and corrected keeping the file not sent again', function (): void {
    InvoiceInput::withFiscalNote(($this->invoice)(), '2027-05-01');
    $invoice = ($this->invoice)();

    expect([$invoice->fiscalNoteNumber, $invoice->fiscalNoteIssuedOn?->format('Y-m-d'), $invoice->hasFiscalPdf, $invoice->hasFiscalXml])->toBe(['2027001', '2027-05-01', true, true])
        ->and(array_values(array_map(static fn (array $o): array => array_values($o), $this->storage->objects)))->toBe([[InvoiceInput::PDF, 'application/pdf'], [InvoiceInput::XML, 'application/xml']])
        ->and(array_keys($this->storage->objects)[0])->toStartWith($this->clinic->value.'/subscriptions/fiscal-notes/')
        ->and(($this->audit)('fiscal_note_registered'))->toEqual([[AsOperator::ID, ['number' => $invoice->number, 'note_number' => '2027001', 'pdf' => true, 'xml' => true]]]);

    ($this->do)('registerFiscalNote', new FiscalNoteData('2027002', '2027-04-30', InvoiceInput::file('%PDF-1.7 corrigida')));

    expect([($this->invoice)()->fiscalNoteNumber, ($this->invoice)()->hasFiscalXml])->toBe(['2027002', true])
        ->and(array_column($this->storage->objects, 'bytes'))->toEqualCanonicalizing([InvoiceInput::XML, '%PDF-1.7 corrigida']);
});

test('RN-ASS-057: PDF and XML up to 5 MB each, by their content', function (): void {
    $big = str_pad('%PDF-', 5 * 1024 * 1024 + 1, 'x');
    $fields = Violated::fields(fn () => ($this->do)('registerFiscalNote', new FiscalNoteData(' ', '', InvoiceInput::file($big), InvoiceInput::file('<html></html>'))));
    $wrong = Violated::error(fn () => ($this->do)('registerFiscalNote', new FiscalNoteData('1', '2027-05-01', InvoiceInput::file('PK'), InvoiceInput::file('PK'))));

    expect($fields)->toBe([['TEXT_REQUIRED', 'number'], ['FISCAL_NOTE_DATE_INVALID', 'issued_on'], ['FISCAL_FILE_TOO_LARGE', 'pdf'], ['FISCAL_FILE_TYPE_NOT_ALLOWED', 'xml']])
        ->and(array_map(static fn ($v): string => $v->message, $wrong->violations))->toBe(['Envie um arquivo PDF.', 'Envie um arquivo XML.'])
        ->and(($this->code)('registerFiscalNote', new FiscalNoteData('1', '2027-05-02')))->toBe('FISCAL_NOTE_DATE_IN_FUTURE')
        ->and($this->storage->puts)->toBe(0);

    ($this->do)('registerFiscalNote', new FiscalNoteData('1', '2027-05-01', InvoiceInput::file(substr($big, 0, -1))));
    expect(($this->invoice)()->hasFiscalPdf)->toBeTrue();
});

test('RN-ASS-057: when the note is not recorded, no file stays in the storage', function (): void {
    ($this->do)('cancel', 'Cortesia');
    $note = fn () => new FiscalNoteData('1', '2027-05-01', InvoiceInput::file(InvoiceInput::PDF));
    expect(($this->code)('registerFiscalNote', $note()))->toBe('INVOICE_CANCELLED')
        ->and($this->storage->puts)->toBe(0);

    $this->clock->setTo('2027-06-01 12:00:00');
    InvoiceInput::issueDue();
    $this->id = InvoiceInput::last($this->clinic)->invoiceId;
    $real = app(InvoiceRepository::class);
    $this->app->instance(InvoiceRepository::class, new class($real) implements InvoiceRepository
    {
        public function __construct(private InvoiceRepository $real) {}

        public function nextNumber(): int
        {
            return $this->real->nextNumber();
        }

        public function getForUpdate(Uuid $id): Invoice
        {
            return $this->real->getForUpdate($id);
        }

        public function all(): array
        {
            return $this->real->all();
        }

        public function save(Invoice $invoice): void
        {
            throw new RuntimeException('Falha de teste.');
        }
    });

    expect(fn () => ($this->do)('registerFiscalNote', $note()))->toThrow(RuntimeException::class, 'Falha de teste.')
        ->and($this->storage->puts)->toBe(1)
        ->and($this->storage->objects)->toBe([]);
});

test('RN-BKO-029: the invoices are listed by account and by state', function (): void {
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    PlanInput::hire($other);
    $this->clock->setTo('2027-05-06 12:00:00');
    $count = static fn (?Uuid $clinic, ?string $state): int => InvoiceInput::manage(static fn (AccountInvoices $i): int => $i->search($clinic, $state, 1, 25)->total);
    $states = static fn (): array => array_map(static fn (string $state): int => $count(null, $state), ['open', 'in_grace', 'delinquent', 'paid', 'cancelled']);

    expect($states())->toBe([1, 0, 0, 0, 0]);
    $this->clock->setTo('2027-05-07 12:00:00');
    expect($states())->toBe([0, 1, 0, 0, 0]);
    $this->clock->setTo('2027-05-16 12:00:00');
    expect($states())->toBe([0, 1, 0, 0, 0]);
    $this->clock->setTo('2027-05-17 12:00:00');
    expect($states())->toBe([0, 0, 1, 0, 0])
        ->and(InvoiceInput::manage(static fn (AccountInvoices $i): string => $i->search(null, null, 1, 25)->invoices[0]->state))->toBe('delinquent');

    ($this->do)('recordPayment', new InvoicePaymentData('2027-05-17', 'pix', 19990));
    $this->clock->setTo('2027-07-01 12:00:00');
    InvoiceInput::issueDue();

    expect($states())->toBe([3, 0, 0, 1, 0])
        ->and([$count($this->clinic, null), $count($other, null), $count($other, 'paid')])->toBe([3, 1, 0]);

    [$first, $second] = InvoiceInput::manage(static fn (AccountInvoices $i): array => [$i->search(null, null, 1, 3), $i->search(null, null, 2, 3)]);
    expect([count($first->invoices), count($second->invoices), $first->total])->toBe([3, 1, 4])
        ->and($first->invoices[0]->number)->toBeGreaterThan($first->invoices[1]->number)
        ->and($second->invoices[0]->invoiceId->value)->toBe($this->id->value);
});

test('RN-ASS-052: the instructions of payment are one text, null until someone writes it', function (): void {
    $read = fn (): ?string => InvoiceInput::manage(static fn (AccountInvoices $i): ?string => $i->paymentInstructions());

    expect($read())->toBeNull();
    InvoiceInput::manage(static fn (AccountInvoices $i) => $i->updatePaymentInstructions('PIX 1'));
    InvoiceInput::manage(static fn (AccountInvoices $i) => $i->updatePaymentInstructions('PIX 2'));
    expect($read())->toBe('PIX 2');
});

test('RN-IAM-001: an invoice is changed only through its own account', function (): void {
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    $wrong = Violated::error(fn () => InvoiceInput::manage(fn (AccountInvoices $i) => $i->cancel($other, $this->id, 'x')));
    $missing = Violated::error(fn () => InvoiceInput::manage(fn (AccountInvoices $i) => $i->cancel(new Uuid('01936a00-0000-7000-8000-0000000000ff'), $this->id, 'x')));

    expect([$wrong->errorCode, $wrong->kind, $missing->errorCode])->toBe(['INVOICE_NOT_FOUND', ErrorKind::NotFound, 'CLINIC_NOT_FOUND'])
        ->and(InvoiceInput::manage(fn (AccountInvoices $i) => $i->find(new Uuid('01936a00-0000-7000-8000-0000000000ff'))))->toBeNull();
});

test('RN-ASS-053: two operators at the same time: the second is refused by the database', function (): void {
    InvoiceInput::manage(fn () => InTenant::run($this->clinic, function (): void {
        $repository = app(PostgresInvoiceRepository::class);
        $first = $repository->getForUpdate($this->id);
        $second = $repository->getForUpdate($this->id);
        $first->cancel('a', $this->clock->now());
        $second->cancel('b', $this->clock->now());
        $repository->save($first);

        expect(Violated::error(fn () => $repository->save($second))->errorCode)->toBe('VERSION_CONFLICT');
    }));
});

test('RN-BKO-016: cancelling and reversing ask for a recent code; without an operator nothing runs', function (): void {
    $calls = [
        'cancel' => fn () => app(AccountInvoices::class)->cancel($this->clinic, $this->id, 'x'),
        'reverse' => fn () => app(AccountInvoices::class)->reversePayment($this->clinic, $this->id, 'x'),
        'pay' => fn () => app(AccountInvoices::class)->recordPayment($this->clinic, $this->id, new InvoicePaymentData('2027-05-01', 'pix', 19990)),
        'discount' => fn () => app(AccountInvoices::class)->grantDiscount($this->clinic, $this->id, 100, 'x'),
        'note' => fn () => app(AccountInvoices::class)->registerFiscalNote($this->clinic, $this->id, new FiscalNoteData('1', '2027-05-01')),
        'instructions' => fn () => app(AccountInvoices::class)->updatePaymentInstructions('x'),
    ];

    foreach ($calls as $name => $call) {
        expect(Violated::error(fn () => OnBackofficeRole::run($call))->errorCode)->toBe('OPERATOR_REQUIRED', $name);
    }

    foreach (['cancel', 'reverse'] as $name) {
        expect(Violated::error(fn () => AsOperator::run(fn () => OnBackofficeRole::run($calls[$name]), recentSecondFactor: false))->errorCode)->toBe('STEP_UP_REQUIRED');
    }
});

test('ADR-0004: the application reads only the invoices of its clinic, never the reasons, and changes none', function (): void {
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));

    expect(InTenant::run($this->clinic, fn (): int => DB::table('subscriptions.invoices')->count('invoice_id')))->toBe(1)
        ->and(InTenant::run($other, fn (): int => DB::table('subscriptions.invoices')->count('invoice_id')))->toBe(0);
});

test('ADR-0004: the application is refused by the database', function (string $sql): void {
    expect(fn () => InTenant::run($this->clinic, fn () => DB::statement($sql)))->toThrow(QueryException::class, 'permission denied');
})->with([
    'the reason of a discount' => ['select discount_reason from subscriptions.invoices'],
    'the reason of a reversal' => ['select reversal_reason from subscriptions.invoice_payments'],
    'paying by itself' => ["update subscriptions.invoices set status = 'paid'"],
    'the view across accounts' => ['select invoice_id from subscriptions.backoffice_invoices'],
    'changing the instructions' => ["update subscriptions.payment_instructions set instructions = 'x'"],
    'the reason of a suspension' => ['select reason from subscriptions.account_suspensions'],
    'lifting a suspension by itself' => ['update subscriptions.account_suspensions set lifted_at = now()'],
]);

test('RN-ASS-054: not even the backoffice deletes an invoice or a payment', function (string $table): void {
    expect(fn () => DB::connection('pgsql_backoffice')->statement("delete from subscriptions.{$table}"))->toThrow(QueryException::class, 'permission denied');
})->with(['invoices', 'invoice_payments']);
