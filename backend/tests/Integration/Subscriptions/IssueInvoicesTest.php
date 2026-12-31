<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\EmailNotices;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\IssueInvoices\BilledAccount;
use OdontoApp\Subscriptions\Application\IssueInvoices\IssueAccountInvoices;
use OdontoApp\Subscriptions\Application\MoveToCurrentVersion\MoveToCurrentVersion;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Infrastructure\Billing\IssueInvoicesCommand;
use OdontoApp\Subscriptions\Infrastructure\Billing\ManualBillingGateway;
use OdontoApp\Subscriptions\Infrastructure\Billing\NoticeInvoiceMailer;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The routine that issues the invoices, on the real roles and under RLS
 * (RN-ASS-050 to RN-ASS-056), and the move to a newer version (RN-ASS-005).
 */

mutates(
    IssueAccountInvoices::class, BilledAccount::class, IssueInvoicesCommand::class, ManualBillingGateway::class, NoticeInvoiceMailer::class,
    MoveToCurrentVersion::class, Subscription::class,
);

beforeEach(function (): void {
    // Approved on 01/03/2027 in São Paulo: trial until 30/04, first invoice on 01/05 (CA-ASS-002).
    $this->clock = new FrozenClock('2027-03-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    app(OperatorRepository::class)->add(Operator::create(new Uuid(AsOperator::ID), new Email(Operators::EMAIL), new PersonName('Helena Prado'), new OperatorPasswordHash('$argon2id$provisoria'), $this->clock->now()));

    $this->account = fn (?Uuid $plan = null, array $contractor = [], array $profile = [], string $email = IdentityInput::TITULAR_EMAIL): Uuid => AsOperator::run(
        static fn (): Uuid => AccountInput::create(AccountInput::contractor($contractor), AccountInput::profile($profile), AccountInput::titular(['email' => $email]), $plan),
    );
    $this->bo = static fn (callable $work): mixed => AsOperator::run(static fn (): mixed => OnBackofficeRole::run($work));
    // The routine at 9h of a day in São Paulo.
    $this->runOn = function (string $day): string {
        $this->clock->setTo("{$day} 12:00:00");

        return InvoiceInput::issueDue();
    };
    $this->starts = static fn (Uuid $clinic): array => array_map(static fn (InvoiceRecord $i): string => $i->periodStartsOn->format('Y-m-d'), InvoiceInput::of($clinic));
    // Only the sender (odonto_system) reads the notices, across the accounts.
    $this->emails = static fn (Uuid $clinic, string $type = 'subscriptions.invoice_issued'): array => DB::connection('pgsql_system')->table('notifications.email_notices')->where('clinic_id', $clinic->value)->where('type', $type)->orderBy('created_at')->get()->all();
});

test('RN-ASS-050: primeira fatura no dia seguinte ao fim do teste (CA-ASS-002)', function (): void {
    $clinic = ($this->account)();

    expect(($this->runOn)('2027-04-30'))->toBe('subscriptions:issue-invoices: 0 fatura(s) emitida(s), 0 conta(s) com erro.')
        ->and(($this->starts)($clinic))->toBe([])
        ->and(($this->runOn)('2027-05-01'))->toBe('subscriptions:issue-invoices: 1 fatura(s) emitida(s), 0 conta(s) com erro.');

    $invoice = InvoiceInput::last($clinic);
    $audit = InTenant::run($clinic, fn () => DB::table('shared.audit_log')->where('action', 'subscriptions.invoice_issued')->first());

    expect([$invoice->state, $invoice->planName, $invoice->planVersion, $invoice->priceCents, $invoice->discountCents])->toBe(['open', 'Essencial', 1, 19990, 0])
        ->and([$invoice->periodStartsOn->format('Y-m-d'), $invoice->periodEndsOn->format('Y-m-d'), $invoice->issuedOn->format('Y-m-d'), $invoice->dueOn->format('Y-m-d'), $invoice->graceEndsOn->format('Y-m-d')])
        ->toBe(['2027-05-01', '2027-05-31', '2027-05-01', '2027-05-06', '2027-05-16'])
        ->and($audit->actor_id)->toBeNull()
        ->and(json_decode($audit->metadata, true))->toEqual(['number' => $invoice->number, 'period_starts_on' => '2027-05-01', 'amount_cents' => 19990]);
});

test('RN-ASS-056: geração idempotente por ciclo', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');

    expect(($this->runOn)('2027-05-01'))->toContain('0 fatura(s)')
        ->and(($this->runOn)('2027-05-31'))->toContain('0 fatura(s)')
        ->and(($this->starts)($clinic))->toBe(['2027-05-01'])
        ->and(($this->emails)($clinic))->toHaveCount(1);
});

test('RN-ASS-056: the database refuses a second invoice of the same cycle', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');

    // The mark of the next cycle is lost: the unique key still protects the clinic.
    ($this->bo)(fn () => InTenant::run($clinic, fn () => DB::table('subscriptions.subscriptions')->update(['next_cycle_on' => '2027-05-01'])));

    expect(InvoiceInput::issueDue())->toBe('subscriptions:issue-invoices: 0 fatura(s) emitida(s), 1 conta(s) com erro.')
        ->and(($this->starts)($clinic))->toBe(['2027-05-01']);
});

test('RN-ASS-050: the day of the cycle is the one of the time zone of the clinic', function (): void {
    $saoPaulo = ($this->account)();
    $noronha = ($this->account)(null, ['document' => ClinicInput::OTHER_CNPJ], ['timeZone' => 'America/Noronha'], 'outra@sorriso.example');

    // 01/05, 02h30 UTC: already 00h30 in Noronha, still 30/04 23h30 in São Paulo.
    $this->clock->setTo('2027-05-01 02:30:00');
    InvoiceInput::issueDue();
    expect([($this->starts)($saoPaulo), ($this->starts)($noronha)])->toBe([[], ['2027-05-01']]);

    $this->clock->setTo('2027-05-01 03:00:00');
    InvoiceInput::issueDue();
    expect(($this->starts)($saoPaulo))->toBe(['2027-05-01'])
        ->and(InvoiceInput::last($saoPaulo)->number)->toBeGreaterThan(InvoiceInput::last($noronha)->number);
});

test('RN-ASS-050: ciclo do dia 31 volta ao dia 31, also when the routine was stopped (CA-ASS-019)', function (): void {
    $clinic = ($this->account)();
    ($this->bo)(fn () => app(AccountSubscriptions::class)->extendTrial($clinic, '2028-01-30', 'Negociação'));

    expect(($this->runOn)('2028-04-02'))->toContain('3 fatura(s)')
        ->and(($this->starts)($clinic))->toBe(['2028-01-31', '2028-02-29', '2028-03-31'])
        // Issued late, each one still has its 5 days to pay.
        ->and(array_map(static fn (InvoiceRecord $i): string => $i->dueOn->format('Y-m-d'), InvoiceInput::of($clinic)))->toBe(['2028-04-07', '2028-04-07', '2028-04-07'])
        ->and(($this->bo)(fn () => app(AccountSubscriptions::class)->of([$clinic]))[$clinic->value]->nextCycleOn->format('Y-m-d'))->toBe('2028-04-30');
});

test('RN-ASS-050: conta bloqueada não gera fatura; the billing comes back on the next cycle after the payment (CA-ASS-020)', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');

    ($this->runOn)('2027-06-01');
    ($this->runOn)('2027-07-01');
    expect(($this->starts)($clinic))->toBe(['2027-05-01']);

    $this->clock->setTo('2027-07-10 12:00:00');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-07-09');
    InvoiceInput::issueDue();
    expect(($this->starts)($clinic))->toBe(['2027-05-01']);

    ($this->runOn)('2027-08-01');
    expect(($this->starts)($clinic))->toBe(['2027-05-01', '2027-08-01']);
});

test('RN-ASS-050: an invoice in grace does not stop the next one', function (): void {
    $plan = PlanInput::create();
    $clinic = ($this->account)($plan);
    ($this->runOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    // As if it had been issued late, on 17/05.
    ($this->bo)(fn () => InTenant::run($clinic, fn () => DB::table('subscriptions.invoices')->update(['due_on' => '2027-05-22'])));
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->reversePayment($clinic, InvoiceInput::last($clinic)->invoiceId, 'Pix devolvido'));

    // The 10th day of grace is 01/06.
    ($this->runOn)('2027-06-01');
    expect(($this->starts)($clinic))->toBe(['2027-05-01', '2027-06-01']);
});

test('RN-ASS-002: a free plan has no invoice', function (): void {
    $clinic = ($this->account)(PlanInput::create(['priceCents' => 0, 'visibleOnSite' => false]));

    expect(($this->runOn)('2027-05-01'))->toContain('0 fatura(s)')
        ->and(($this->starts)($clinic))->toBe([])
        ->and(($this->emails)($clinic))->toBe([]);
});

test('RN-ASS-003: a yearly plan is charged once a year', function (): void {
    $clinic = ($this->account)(PlanInput::create(['billingPeriod' => 'yearly', 'priceCents' => 199900]));
    ($this->runOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    ($this->runOn)('2028-04-30');
    expect(($this->starts)($clinic))->toBe(['2027-05-01']);

    ($this->runOn)('2028-05-01');
    expect(($this->starts)($clinic))->toBe(['2027-05-01', '2028-05-01']);
});

test('RN-ASS-051: the invoice keeps the fiscal data of the day it was issued (CA-ASS-012, CA-ASS-017)', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    ($this->bo)(function () use ($clinic): void {
        app(ClinicAccounts::class)->updateProfile($clinic, AccountInput::profile(['fiscalAddress' => [...ClinicInput::address(), 'number' => '999'], 'invoiceEmail' => 'novo@sorriso.example']));
        app(ClinicAccounts::class)->changeContractor($clinic, AccountInput::contractor(['document' => ClinicInput::OTHER_CNPJ, 'legalName' => 'Sorriso Nova Ltda.']), 'Mudou de empresa');
    });
    ($this->runOn)('2027-06-01');

    $digits = static fn (string $document): string => (string) preg_replace('/[^0-9A-Z]/', '', $document);
    [$may, $june] = InvoiceInput::of($clinic);
    expect([$may->billedTo['document'], $may->billedTo['legalName'], $may->billedTo['email'], $may->billedTo['address']['number']])
        ->toBe([$digits(ClinicInput::CNPJ), 'Clínica Sorriso Exemplo Ltda.', 'financeiro@sorriso.example', ClinicInput::address()['number']])
        ->and([$june->billedTo['document'], $june->billedTo['legalName'], $june->billedTo['email'], $june->billedTo['address']['number']])
        ->toBe([$digits(ClinicInput::OTHER_CNPJ), 'Sorriso Nova Ltda.', 'novo@sorriso.example', '999']);
});

test('RN-ASS-052: the titular receives the invoice with the instructions of payment of the platform', function (): void {
    $clinic = ($this->account)();
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->updatePaymentInstructions('Rascunho'));
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->updatePaymentInstructions("PIX: financeiro@odontoapp.example\nBanco 000"));
    ($this->runOn)('2027-05-01');

    $number = InvoiceInput::last($clinic)->number;
    [$email] = ($this->emails)($clinic);

    expect([$email->recipient_email, $email->recipient_name])->toBe([IdentityInput::TITULAR_EMAIL, 'Maria Teles'])
        ->and($email->subject)->toBe("Fatura nº {$number} do OdontoApp: R$ 199,90, vence em 06/05/2027")
        ->and($email->body)->toBe(<<<TEXT
        Olá, Maria Teles.

        A fatura da Clínica Sorriso no OdontoApp está disponível.

        Fatura: nº {$number}
        Plano: Essencial
        Período: 01/05/2027 a 31/05/2027
        Valor: R$ 199,90
        Vencimento: 06/05/2027

        Como pagar:
        PIX: financeiro@odontoapp.example
        Banco 000

        A nota fiscal é enviada separadamente. Esta fatura não é documento fiscal.
        TEXT);
});

test('RN-ASS-052: without instructions, or without a titular, the e-mail still goes out', function (): void {
    $clinic = ClinicInput::register();
    PlanInput::hire($clinic);
    ($this->runOn)('2027-05-01');
    [$email] = ($this->emails)($clinic);

    expect($email->body)->toContain(ManualBillingGateway::WITHOUT_INSTRUCTIONS)
        ->and($email->recipient_email)->toBe(InvoiceInput::last($clinic)->billedTo['email']);
});

test('RN-ASS-050: an account that fails does not stop the others, and nothing of it stays', function (): void {
    $broken = ($this->account)();
    $fine = ($this->account)(null, ['document' => ClinicInput::OTHER_CNPJ], ['tradeName' => 'Odonto Vivo'], 'outra@sorriso.example');
    $real = app(EmailNotices::class);
    $this->app->instance(EmailNotices::class, new class($real) implements EmailNotices
    {
        public function __construct(private EmailNotices $real) {}

        public function queue(EmailNotice $notice): void
        {
            if ($notice->email === IdentityInput::TITULAR_EMAIL) {
                throw new RuntimeException('Falha de teste.');
            }

            $this->real->queue($notice);
        }
    });
    $this->app->forgetInstance(InvoiceMailer::class);

    $this->clock->setTo('2027-05-01 12:00:00');
    $this->artisan('subscriptions:issue-invoices')->expectsOutputToContain('1 fatura(s) emitida(s), 1 conta(s) com erro.')->assertFailed();

    expect(($this->starts)($broken))->toBe([])
        ->and(($this->starts)($fine))->toBe(['2027-05-01'])
        ->and(config('database.default'))->not->toBe('pgsql_backoffice');
});

test('RN-ASS-005: the operator moves an account to the new version; the new price waits 30 days', function (): void {
    $plan = PlanInput::create();
    $clinic = ($this->account)($plan);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($plan, PlanInput::data(['priceCents' => 24990, 'maxUsers' => null, 'maxProfessionals' => 1500]), 1));
    $of = fn () => ($this->bo)(fn () => app(AccountSubscriptions::class)->of([$clinic]))[$clinic->value];

    // The notice is of 03/05: 30 days later is 02/06, after the invoice of June.
    ($this->runOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    $this->clock->setTo('2027-05-03 12:00:00');
    expect(($this->bo)(fn () => app(AccountSubscriptions::class)->outdated($plan)))->toEqual([$clinic]);
    ($this->bo)(fn () => app(AccountSubscriptions::class)->moveToCurrentVersion($clinic));

    expect([$of()->planVersion, $of()->maxUsers, $of()->newPriceFrom?->format('Y-m-d'), $of()->billedPriceCents, $of()->billedPeriod])->toBe([2, null, '2027-06-02', 19990, 'monthly'])
        ->and(($this->bo)(fn () => app(AccountSubscriptions::class)->outdated($plan)))->toBe([])
        ->and(Violated::error(fn () => ($this->bo)(fn () => app(AccountSubscriptions::class)->moveToCurrentVersion($clinic)))->errorCode)->toBe('SUBSCRIPTION_ALREADY_CURRENT');

    [$email] = ($this->emails)($clinic, 'subscriptions.plan_version_changed');
    expect([$email->recipient_email, $email->subject])->toBe([IdentityInput::TITULAR_EMAIL, 'Mudança no plano Essencial do OdontoApp'])
        ->and($email->body)->toBe(<<<'TEXT'
        Olá, Maria Teles.

        O plano Essencial, da Clínica Sorriso, mudou.

        Limites, a partir de hoje:
        - Dentistas: 1.500
        - Usuários: ilimitado
        - Armazenamento de exames: 20 GB

        Preço: R$ 249,90 por mês, nas faturas emitidas a partir de 02/06/2027. Até lá, vale o preço atual.

        Em caso de dúvida, responda a este e-mail.
        TEXT)
        ->and(json_decode(InTenant::run($clinic, fn () => DB::table('shared.audit_log')->where('action', 'subscriptions.version_changed')->value('metadata')), true))
        ->toEqual(['from' => 1, 'to' => 2, 'new_price_from' => '2027-06-02']);

    ($this->runOn)('2027-06-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-06-01');
    expect($of()->newPriceFrom?->format('Y-m-d'))->toBe('2027-06-02');
    ($this->runOn)('2027-07-01');

    expect(array_map(static fn (InvoiceRecord $i): array => [$i->planVersion, $i->priceCents], InvoiceInput::of($clinic)))->toBe([[1, 19990], [1, 19990], [2, 24990]])
        ->and([$of()->newPriceFrom, $of()->billedPriceCents])->toBe([null, 24990]);
});

test('RN-ASS-005: the new price is in the invoice issued exactly 30 days after the notice', function (): void {
    $plan = PlanInput::create();
    $clinic = ($this->account)($plan);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($plan, PlanInput::data(['priceCents' => 24990]), 1));
    $this->clock->setTo('2027-04-01 12:00:00');
    ($this->bo)(fn () => app(AccountSubscriptions::class)->moveToCurrentVersion($clinic));
    ($this->runOn)('2027-05-01');

    expect(InvoiceInput::last($clinic)->priceCents)->toBe(24990);
});

test('RN-ASS-005: a second change before the 30 days keeps the price the clinic was paying', function (): void {
    $plan = PlanInput::create();
    $clinic = ($this->account)($plan);
    $move = fn () => ($this->bo)(fn () => app(AccountSubscriptions::class)->moveToCurrentVersion($clinic));
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($plan, PlanInput::data(['priceCents' => 24990]), 1));
    $this->clock->setTo('2027-04-10 12:00:00');
    $move();
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($plan, PlanInput::data(['priceCents' => 29990]), 2));
    $this->clock->setTo('2027-04-20 12:00:00');
    $move();
    ($this->runOn)('2027-05-01');

    expect(InvoiceInput::last($clinic)->priceCents)->toBe(19990);
});

test('T-099: without an operator nobody moves an account to a new version', function (): void {
    $clinic = ($this->account)();

    expect(Violated::error(fn () => OnBackofficeRole::run(fn () => app(AccountSubscriptions::class)->moveToCurrentVersion($clinic)))->errorCode)->toBe('OPERATOR_REQUIRED');
});
