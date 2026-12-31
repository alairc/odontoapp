<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\EmailNotices;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\AccountStanding\CheckAccountStanding;
use OdontoApp\Subscriptions\Application\AccountStanding\DelinquencyAnnouncer;
use OdontoApp\Subscriptions\Application\ManageInvoices\InvoiceDesk;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Application\SuspendAccount\ReactivateAccount;
use OdontoApp\Subscriptions\Application\SuspendAccount\SuspendAccount;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSituations;
use OdontoApp\Subscriptions\Infrastructure\Billing\AccountRoutine;
use OdontoApp\Subscriptions\Infrastructure\Billing\CheckAccountsCommand;
use OdontoApp\Subscriptions\Infrastructure\Billing\NoticeInvoiceMailer;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresAccountStandings;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSuspensionRepository;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SituationInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The situation of the accounts on the real roles and under RLS: the notices of
 * the routine (RN-ASS-042, 060, 061), the end of the block (RN-ASS-065) and the
 * suspension (RN-BKO-023).
 */

mutates(
    CheckAccountStanding::class, DelinquencyAnnouncer::class, InvoiceDesk::class, SuspendAccount::class, ReactivateAccount::class,
    AccountRoutine::class, CheckAccountsCommand::class, NoticeInvoiceMailer::class, PostgresAccountSituations::class,
    PostgresAccountStandings::class, PostgresSuspensionRepository::class, Subscription::class,
);

beforeEach(function (): void {
    // Approved on 01/03/2027 in São Paulo: trial until 30/04, first invoice on 01/05, due on 06/05, grace until 16/05.
    $this->clock = new FrozenClock('2027-03-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    app(OperatorRepository::class)->add(Operator::create(new Uuid(AsOperator::ID), new Email(Operators::EMAIL), new PersonName('Helena Prado'), new OperatorPasswordHash('$argon2id$provisoria'), $this->clock->now()));
    $this->account = static fn (?Uuid $plan = null, array $contractor = [], array $profile = [], string $email = IdentityInput::TITULAR_EMAIL): Uuid => AsOperator::run(
        static fn (): Uuid => AccountInput::create(AccountInput::contractor($contractor), AccountInput::profile($profile), AccountInput::titular(['email' => $email]), $plan),
    );
    // Both routines at 9h of a day in São Paulo.
    $this->runOn = function (string $day): string {
        $this->clock->setTo("{$day} 12:00:00");
        InvoiceInput::issueDue();

        return SituationInput::check();
    };
    $this->emails = static fn (Uuid $clinic, string $type): array => DB::connection('pgsql_system')->table('notifications.email_notices')->where('clinic_id', $clinic->value)->where('type', "subscriptions.{$type}")->orderBy('created_at')->orderBy('notice_id')->get()->all();
    $this->events = static fn (Uuid $clinic): array => DB::connection('pgsql_system')->table('shared.outbox_messages')->where('clinic_id', $clinic->value)->where('event_name', 'like', 'subscriptions.%')->orderBy('event_id')->get()
        ->map(static fn (stdClass $row): array => [$row->event_name, json_decode($row->payload, true)])->all();
});

test('RN-ASS-042: the titular is warned 10 and 3 days before the end of the trial, once each', function (): void {
    $clinic = ($this->account)();
    expect(($this->runOn)('2027-04-19'))->toBe('subscriptions:check-accounts: 1 conta(s) conferida(s), 0 com erro.')
        ->and(($this->emails)($clinic, 'trial_ending'))->toBe([]);

    foreach (['2027-04-20', '2027-04-20', '2027-04-26', '2027-04-27', '2027-04-30', '2027-05-01'] as $day) {
        ($this->runOn)($day);
    }

    $emails = ($this->emails)($clinic, 'trial_ending');
    expect(array_map(static fn (stdClass $e): string => substr($e->created_at, 0, 10), $emails))->toBe(['2027-04-20', '2027-04-27'])
        ->and([$emails[0]->recipient_email, $emails[0]->subject])->toBe([IdentityInput::TITULAR_EMAIL, 'Seu teste do OdontoApp termina em 30/04/2027'])
        ->and($emails[0]->body)->toBe(<<<'TEXT'
        Olá, Maria Teles.

        O período de teste da Clínica Sorriso termina em 30/04/2027.

        A primeira fatura do plano Essencial, de R$ 199,90 por mês, sai em 01/05/2027. Você não precisa fazer nada para continuar usando.

        Em caso de dúvida, responda a este e-mail.
        TEXT);
});

test('RN-ASS-042: an extended trial warns again before the new end; an account without invoices, never', function (): void {
    $clinic = ($this->account)();
    $free = ($this->account)(PlanInput::create(['priceCents' => 0, 'visibleOnSite' => false]), ['document' => ClinicInput::OTHER_CNPJ], [], 'outra@sorriso.example');
    ($this->runOn)('2027-04-20');
    AsOperator::run(static fn () => OnBackofficeRole::run(static fn () => app(AccountSubscriptions::class)->extendTrial($clinic, '2027-05-31', 'Negociação')));
    ($this->runOn)('2027-04-21');
    expect(($this->emails)($clinic, 'trial_ending'))->toHaveCount(1);
    ($this->runOn)('2027-05-21');

    expect(array_column(($this->emails)($clinic, 'trial_ending'), 'subject'))->toBe(['Seu teste do OdontoApp termina em 30/04/2027', 'Seu teste do OdontoApp termina em 31/05/2027'])
        ->and(($this->emails)($free, 'trial_ending'))->toBe([]);
});

test('RN-ASS-060: the titular receives one e-mail when the invoice enters the grace', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');
    ($this->runOn)('2027-05-06');
    expect(($this->emails)($clinic, 'invoice_overdue'))->toBe([])
        ->and(SituationInput::of($clinic)->graceEndsOn)->toBeNull();

    ($this->runOn)('2027-05-07');
    ($this->runOn)('2027-05-16');
    $number = InvoiceInput::last($clinic)->number;
    [$email] = $emails = ($this->emails)($clinic, 'invoice_overdue');

    expect($emails)->toHaveCount(1)
        ->and([$email->recipient_email, $email->subject])->toBe([IdentityInput::TITULAR_EMAIL, "Fatura nº {$number} do OdontoApp venceu em 06/05/2027"])
        ->and($email->body)->toBe(<<<TEXT
        Olá, Maria Teles.

        A fatura nº {$number} da Clínica Sorriso, de R$ 199,90, venceu em 06/05/2027 e continua em aberto.

        Regularize até 16/05/2027 para evitar o bloqueio do acesso. Até lá, o OdontoApp funciona normalmente.

        Como pagar:
        Para receber os dados de pagamento, responda a este e-mail.

        Se você já pagou, responda a este e-mail.
        TEXT)
        ->and(($this->events)($clinic))->toBe([])
        ->and([SituationInput::of($clinic)->state, SituationInput::of($clinic)->graceEndsOn?->format('Y-m-d')])->toBe(['active', '2027-05-16']);
});

test('RN-ASS-061: on the 11th day the block is told once, by event and e-mail', function (): void {
    $clinic = ($this->account)();
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->updatePaymentInstructions('PIX: financeiro@odontoapp.example'));
    ($this->runOn)('2027-05-01');
    ($this->runOn)('2027-05-17');
    ($this->runOn)('2027-05-18');
    // CA-ASS-013: 200 days later nothing new happens, and nobody closes the account.
    ($this->runOn)('2027-12-02');

    $subscription = InTenant::run($clinic, static fn (): string => DB::table('subscriptions.subscriptions')->value('subscription_id'));
    $number = InvoiceInput::last($clinic)->number;
    [$email] = $emails = ($this->emails)($clinic, 'account_blocked');
    $situation = SituationInput::of($clinic);

    expect($emails)->toHaveCount(1)
        ->and(($this->events)($clinic))->toBe([['subscriptions.subscription_became_delinquent.v1', ['subscription_id' => $subscription, 'delinquent_since' => '2027-05-17']]])
        ->and([$email->recipient_email, $email->subject])->toBe([IdentityInput::TITULAR_EMAIL, 'Acesso ao OdontoApp bloqueado por fatura em atraso'])
        ->and($email->body)->toBe(<<<TEXT
        Olá, Maria Teles.

        O acesso da Clínica Sorriso ao OdontoApp foi bloqueado por falta de pagamento.

        Em atraso:
        - Fatura nº {$number}, R$ 199,90, vencida em 06/05/2027

        Os dados da clínica estão guardados, e os links de anamnese já enviados aos pacientes continuam funcionando. O acesso volta assim que o pagamento for registrado.

        Como pagar:
        PIX: financeiro@odontoapp.example

        Se você já pagou, responda a este e-mail.
        TEXT)
        ->and([$situation->state, $situation->daysDelinquent, $situation->delinquentSince?->format('Y-m-d'), $situation->graceEndsOn])->toBe(['delinquent', 200, '2027-05-17', null]);
});

test('RN-ASS-061: the e-mail of the block lists only the invoices past the grace', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    ($this->runOn)('2027-06-01');
    ($this->runOn)('2027-06-17');
    [$may, $june] = InvoiceInput::of($clinic);

    expect(($this->emails)($clinic, 'account_blocked')[0]->body)->toContain("- Fatura nº {$june->number},")->not->toContain("nº {$may->number},");
});

test('RN-ASS-061: a routine that comes late tells the day the block really began', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');
    ($this->runOn)('2027-05-25');

    expect(($this->events)($clinic)[0][1]['delinquent_since'])->toBe('2027-05-17');
});

test('RN-ASS-061: the day is the one of the time zone of the clinic', function (): void {
    $saoPaulo = ($this->account)();
    $noronha = ($this->account)(null, ['document' => ClinicInput::OTHER_CNPJ], ['timeZone' => 'America/Noronha'], 'outra@sorriso.example');
    ($this->runOn)('2027-05-01');

    // 17/05, 02h30 UTC: already 00h30 in Noronha, still 16/05 23h30 in São Paulo.
    $this->clock->setTo('2027-05-17 02:30:00');
    SituationInput::check();

    expect([SituationInput::of($saoPaulo)->state, SituationInput::of($noronha)->state])->toBe(['active', 'delinquent'])
        ->and([($this->events)($saoPaulo), count(($this->events)($noronha))])->toBe([[], 1]);
});

test('RN-ASS-065: paying every invoice past the grace frees the account at once, and says so', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    ($this->runOn)('2027-06-01');
    // Two invoices past the grace: the payment of May is taken back.
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->reversePayment($clinic, InvoiceInput::of($clinic)[0]->invoiceId, 'Pix devolvido'));
    ($this->runOn)('2027-06-20');
    [$may, $june] = InvoiceInput::of($clinic);

    InvoiceInput::pay($june, '2027-06-20');
    expect(SituationInput::of($clinic)->state)->toBe('delinquent')
        ->and(array_column(($this->events)($clinic), 0))->toBe(['subscriptions.subscription_became_delinquent.v1']);

    $this->clock->advance('PT1M');
    InvoiceInput::pay($may, '2027-06-20');
    SituationInput::check();
    expect(SituationInput::of($clinic)->state)->toBe('active')
        ->and(array_column(($this->events)($clinic), 0))->toBe(['subscriptions.subscription_became_delinquent.v1', 'subscriptions.subscription_reactivated.v1'])
        ->and(($this->events)($clinic)[1][1]['reactivated_on'])->toBe('2027-06-20');
});

test('RN-ASS-054: estorno depois da carência bloqueia a conta, and it is told again', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    $this->clock->setTo('2027-05-20 12:00:00');
    expect(SituationInput::of($clinic)->state)->toBe('active');

    InvoiceInput::manage(fn (AccountInvoices $i) => $i->reversePayment($clinic, InvoiceInput::last($clinic)->invoiceId, 'Pix devolvido'));

    expect([SituationInput::of($clinic)->state, SituationInput::of($clinic)->daysDelinquent])->toBe(['delinquent', 4])
        ->and(array_column(($this->events)($clinic), 0))->toBe(['subscriptions.subscription_became_delinquent.v1'])
        ->and(($this->emails)($clinic, 'account_blocked'))->toHaveCount(1);

    // Cancelled, the invoice blocks nobody.
    $this->clock->advance('PT1M');
    InvoiceInput::manage(fn (AccountInvoices $i) => $i->cancel($clinic, InvoiceInput::last($clinic)->invoiceId, 'Cortesia'));
    expect(SituationInput::of($clinic)->state)->toBe('active')
        ->and(($this->events)($clinic))->toHaveCount(2);
});

test('RN-BKO-023: suspending and reactivating need a reason and stay in the audit of the clinic', function (): void {
    $clinic = ($this->account)();
    $this->clock->setTo('2027-03-10 12:00:00');

    expect(Violated::error(fn () => SituationInput::suspend($clinic, '  '))->errorCode)->toBe('REASON_REQUIRED')
        ->and(Violated::error(fn () => SituationInput::reactivate($clinic))->errorCode)->toBe('ACCOUNT_NOT_SUSPENDED');

    SituationInput::suspend($clinic, 'Suspeita de fraude');
    $suspended = SituationInput::of($clinic);
    expect([$suspended->state, $suspended->suspensionReason, $suspended->suspendedAt?->format('Y-m-d H:i')])->toBe(['suspended', 'Suspeita de fraude', '2027-03-10 12:00'])
        ->and(Violated::error(fn () => SituationInput::suspend($clinic))->errorCode)->toBe('ACCOUNT_ALREADY_SUSPENDED')
        ->and(Violated::error(fn () => SituationInput::reactivate($clinic, ''))->errorCode)->toBe('REASON_REQUIRED');

    $this->clock->advance('P2D');
    SituationInput::reactivate($clinic, 'Documentos conferidos');
    $back = SituationInput::of($clinic);
    $audits = InTenant::run($clinic, static fn (): array => DB::table('shared.audit_log')->where('subject_type', 'subscriptions.suspension')->orderBy('occurred_at')->get()->map(static fn (stdClass $row): array => [$row->action, $row->actor_id, json_decode($row->metadata, true)])->all());

    // The trial is not stretched: it is still the one of 01/03.
    expect([$back->state, $back->suspendedAt, $back->suspensionReason])->toBe(['trial', null, null])
        ->and($audits)->toBe([
            ['subscriptions.account_suspended', AsOperator::ID, ['reason' => 'Suspeita de fraude']],
            ['subscriptions.account_reactivated', AsOperator::ID, ['reason' => 'Documentos conferidos']],
        ]);

    // A second suspension is a new row; the first one stays.
    $this->clock->advance('P1D');
    SituationInput::suspend($clinic, 'Outra vez');
    $rows = OnBackofficeRole::run(static fn (): array => InTenant::run($clinic, static fn (): array => DB::table('subscriptions.account_suspensions')->orderBy('suspended_at')->get(['suspended_on', 'lifted_on', 'reason', 'lift_reason'])->map(static fn (stdClass $r): array => (array) $r)->all()));
    expect($rows)->toBe([
        ['suspended_on' => '2027-03-10', 'lifted_on' => '2027-03-12', 'reason' => 'Suspeita de fraude', 'lift_reason' => 'Documentos conferidos'],
        ['suspended_on' => '2027-03-13', 'lifted_on' => null, 'reason' => 'Outra vez', 'lift_reason' => null],
    ]);
});

test('RN-BKO-023: an account without plan is suspended too', function (): void {
    $clinic = ClinicInput::register();
    expect(SituationInput::of($clinic)->state)->toBe('active');

    SituationInput::suspend($clinic);

    expect(SituationInput::of($clinic)->state)->toBe('suspended');
});

test('RN-BKO-023: only an operator suspends, and only an account that exists', function (): void {
    $clinic = ($this->account)();
    $as = fn (callable $work) => Violated::error(fn () => OnBackofficeRole::run(fn () => $work(app(AccountSituations::class))))->errorCode;

    expect($as(fn (AccountSituations $s) => $s->suspend($clinic, 'x')))->toBe('OPERATOR_REQUIRED')
        ->and($as(fn (AccountSituations $s) => $s->reactivate($clinic, 'x')))->toBe('OPERATOR_REQUIRED')
        ->and(Violated::error(fn () => SituationInput::suspend(new Uuid('01936a00-0000-7000-8000-0000000000ff')))->errorCode)->toBe('CLINIC_NOT_FOUND');
});

test('RN-ASS-050: a suspended account has no invoice; the billing comes back on the next cycle', function (): void {
    $clinic = ($this->account)();
    $starts = static fn (): array => array_map(static fn (InvoiceRecord $i): string => $i->periodStartsOn->format('Y-m-d'), InvoiceInput::of($clinic));
    $this->clock->setTo('2027-04-20 12:00:00');
    SituationInput::suspend($clinic);
    ($this->runOn)('2027-05-01');
    // Lifted on 10/05 with the routine stopped since 01/05: the cycle of May stays without invoice.
    $this->clock->setTo('2027-05-10 12:00:00');
    SituationInput::reactivate($clinic);
    ($this->runOn)('2027-05-10');
    expect($starts())->toBe([]);

    ($this->runOn)('2027-06-01');
    expect($starts())->toBe(['2027-06-01']);
});

test('RN-ASS-050: the suspension counts on the day the cycle starts, also when the routine is late (T-366)', function (string $suspend, string $lift, array $expected): void {
    $clinic = ($this->account)();
    $this->clock->setTo("{$suspend} 12:00:00");
    SituationInput::suspend($clinic);
    $this->clock->setTo("{$lift} 12:00:00");
    SituationInput::reactivate($clinic);
    ($this->runOn)('2027-05-20');

    expect(array_map(static fn (InvoiceRecord $i): string => $i->periodStartsOn->format('Y-m-d'), InvoiceInput::of($clinic)))->toBe($expected);
})->with([
    'suspended on the day' => ['2027-05-01', '2027-05-10', []],
    'lifted on the day' => ['2027-04-20', '2027-05-01', ['2027-05-01']],
    'suspended after' => ['2027-05-02', '2027-05-10', ['2027-05-01']],
]);

test('RN-ASS-061: a suspended account receives no notice; reactivated in debt, it is delinquent and told', function (): void {
    $clinic = ($this->account)();
    ($this->runOn)('2027-05-01');
    SituationInput::suspend($clinic);
    ($this->runOn)('2027-05-07');
    ($this->runOn)('2027-05-17');
    $suspended = SituationInput::of($clinic);
    expect([$suspended->state, $suspended->daysDelinquent])->toBe(['suspended', 1])
        ->and(($this->events)($clinic))->toBe([])
        ->and([...($this->emails)($clinic, 'invoice_overdue'), ...($this->emails)($clinic, 'account_blocked')])->toBe([]);

    SituationInput::reactivate($clinic);
    expect(SituationInput::of($clinic)->state)->toBe('delinquent');
    SituationInput::check();
    expect(($this->events)($clinic))->toHaveCount(1)
        ->and(($this->emails)($clinic, 'account_blocked'))->toHaveCount(1);
});

test('RN-ASS-066: the list answers every account asked, in the calendar of Brasília', function (): void {
    $sorriso = ($this->account)();
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    ($this->runOn)('2027-05-01');
    $this->clock->setTo('2027-05-18 02:59:00');

    $of = SituationInput::manage(static fn (AccountSituations $s): array => $s->of([$sorriso, $other]));

    expect(array_keys($of))->toBe([$sorriso->value, $other->value])
        ->and([$of[$sorriso->value]->state, $of[$sorriso->value]->daysDelinquent, $of[$other->value]->state])->toBe(['delinquent', 1, 'active']);
});

test('RN-ASS-061: an account that fails does not stop the others', function (): void {
    $broken = ($this->account)();
    $fine = ($this->account)(null, ['document' => ClinicInput::OTHER_CNPJ], [], 'outra@sorriso.example');
    ($this->runOn)('2027-05-01');
    $real = app(EmailNotices::class);
    $this->app->instance(EmailNotices::class, new class($real) implements EmailNotices
    {
        public function __construct(private EmailNotices $real) {}

        public function queue(EmailNotice $notice): void
        {
            $notice->email === IdentityInput::TITULAR_EMAIL ? throw new RuntimeException('Falha de teste.') : $this->real->queue($notice);
        }
    });
    $this->app->forgetInstance(InvoiceMailer::class);
    $this->clock->setTo('2027-05-17 12:00:00');

    $this->artisan('subscriptions:check-accounts')->expectsOutputToContain('1 conta(s) conferida(s), 1 com erro.')->assertFailed();

    // The access did not depend on the routine.
    expect([SituationInput::of($broken)->state, SituationInput::of($fine)->state])->toBe(['delinquent', 'delinquent'])
        ->and([($this->events)($broken), count(($this->events)($fine))])->toBe([[], 1])
        ->and(config('database.default'))->not->toBe('pgsql_backoffice');
});
