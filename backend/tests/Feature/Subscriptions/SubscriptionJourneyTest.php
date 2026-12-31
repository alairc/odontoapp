<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicePage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups\SignupPage;
use OdontoApp\Notifications\Infrastructure\Delivery\EmailDispatcher;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use Symfony\Component\Mime\Email;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SignupInput;

/*
 * One clinic from the site to the second month, through what each person really
 * uses: the public API, the screens of the backoffice, the scheduled routines and
 * the API of the application. The rules of each step have their own tests; this
 * one holds the steps together. No mutates(): it would judge mutants of the
 * whole phase.
 */

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    $this->server = BrokenMailServer::install();
    $this->server->down = false;
    $this->invitations = IdentityInput::mailer();

    // One hour of the scheduler: the invoices, the notices and their e-mails.
    $this->routines = function (): void {
        Artisan::call('subscriptions:issue-invoices');
        Artisan::call('subscriptions:check-accounts');
        app(EmailDispatcher::class)->sendDue(50);
    };
    $this->subjects = function (): array {
        $subjects = array_map(static fn (Email $mail): ?string => $mail->getSubject(), $this->server->taken);
        $this->server->taken = [];

        return $subjects;
    };
    // A new browser each time, since weeks go by between the steps.
    $this->logIn = function (): TestResponse {
        $this->withHeader('Origin', (string) config('app.url'));
        app('session')->driver()->flush();
        app('auth')->forgetGuards();

        return $this->postJson('/api/v1/auth/login', ['email' => SignupInput::EMAIL, 'password' => IdentityInput::PASSWORD]);
    };
    $this->status = fn (): array => $this->getJson('/api/v1/subscription/status')->assertOk()->json('data');
    // Helena exists: the audit of the backoffice keeps who did it.
    BackofficeFlow::create();
    $helena = (string) DB::connection('pgsql_backoffice')->table('backoffice.operators')->value('operator_id');
    $this->backoffice = static fn (callable $work): mixed => AsOperator::run(static fn (): mixed => OnBackofficeRole::run($work), $helena);
});

test('RN-ASS-020, RN-ASS-040, RN-ASS-060, RN-ASS-062 and RN-ASS-065: from the site to the trial, the grace, the block and the payment', function (): void {
    $plan = PlanInput::create();
    InvoiceInput::manage(static fn (AccountInvoices $invoices) => $invoices->updatePaymentInstructions('Pix: financeiro@odontoapp.example'));

    // 1 March: the sign-up on the site and the link of the e-mail.
    $signup = $this->postJson('/api/v1/public/signups', [...SignupInput::body($plan), 'captcha' => SignupInput::captcha()])->assertCreated()->json('data.signup_id');
    $this->postJson('/api/v1/public/signups/confirmation', ['signup_id' => $signup, 'token' => SignupInput::token($this->server)])->assertNoContent();
    ($this->logIn)()->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');

    // The team approves; the titular creates the password by the invitation.
    ($this->backoffice)(static fn () => Livewire::test(SignupPage::class, ['signupId' => $signup])
        ->callAction('approve', ['plan_id' => $plan->value, 'kind' => 'professional', 'agenda_color' => 'blue', 'cro_number' => '12345', 'cro_state' => 'SP'])
        ->assertHasNoErrors());
    $letter = $this->invitations->last();
    $this->postJson('/api/v1/invitations/accept', ['token' => $letter->token, 'password' => IdentityInput::PASSWORD, 'password_confirmation' => IdentityInput::PASSWORD])->assertCreated();
    $clinic = new Uuid((string) DB::connection('pgsql_backoffice')->table('subscriptions.signups')->where('signup_id', $signup)->value('account_id'));
    ($this->routines)();
    ($this->subjects)();

    // The trial: everything open, nothing to pay.
    ($this->logIn)()->assertNoContent();
    expect(($this->status)())->toMatchArray(['status' => 'trial', 'trial' => ['ends_on' => '2027-04-30', 'days_left' => 60], 'overdue' => null]);
    $this->getJson('/api/v1/subscription')->assertOk()->assertJsonPath('data.plan_name', 'Essencial')->assertJsonPath('data.next_invoice_on', '2027-05-01');
    $this->getJson('/api/v1/subscription/invoices')->assertOk()->assertJsonPath('data', []);
    $this->postJson('/api/v1/patients', ['name' => 'Mariana Lopes'])->assertCreated();

    // 27 April: three days left.
    $this->clock->setTo('2027-04-27 09:00:00');
    ($this->routines)();
    expect(($this->subjects)())->toHaveCount(1);

    // 1 May: the first invoice, due on the 6th.
    $this->clock->setTo('2027-05-01 09:00:00');
    ($this->routines)();
    expect(($this->subjects)())->toHaveCount(1);
    ($this->logIn)()->assertNoContent();
    expect(($this->status)())->toMatchArray(['status' => 'active', 'trial' => null, 'overdue' => null]);
    $this->getJson('/api/v1/subscription/invoices')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.due_on', '2027-05-06');

    // 7 May: the grace. The clinic still works.
    $this->clock->setTo('2027-05-07 09:00:00');
    ($this->routines)();
    expect(($this->subjects)())->toHaveCount(1);
    ($this->logIn)()->assertNoContent();
    expect(($this->status)()['overdue'])->toBe(['due_on' => '2027-05-06', 'days_overdue' => 1, 'regularize_by' => '2027-05-16']);
    $this->getJson('/api/v1/patients')->assertOk();

    // 17 May: the block. The titular still gets in to see what to pay.
    $this->clock->setTo('2027-05-17 09:00:00');
    ($this->routines)();
    expect(($this->subjects)())->toHaveCount(1);
    ($this->logIn)()->assertNoContent();
    $this->getJson('/api/v1/patients')->assertStatus(402)->assertJsonPath('code', 'ACCOUNT_DELINQUENT');
    expect(($this->status)())->toMatchArray(['status' => 'delinquent', 'payment_instructions' => 'Pix: financeiro@odontoapp.example']);
    $invoice = InvoiceInput::last($clinic);
    $this->getJson('/api/v1/subscription/invoices')->assertOk()->assertJsonPath('data.0.invoice_id', $invoice->invoiceId->value);

    // The team records the payment: free on the next request, with everything as it was.
    ($this->backoffice)(static fn () => Livewire::test(InvoicePage::class, ['invoiceId' => $invoice->invoiceId->value])
        ->callAction('pay', data: ['paid_on' => '2027-05-17', 'method' => 'pix', 'amount' => '199,90'])
        ->assertHasNoErrors()->assertNotified('Pagamento registrado.'));
    app('auth')->forgetGuards();
    ($this->logIn)()->assertNoContent();
    $this->getJson('/api/v1/patients')->assertOk()->assertJsonPath('data.0.name', 'Mariana Lopes');
    expect(($this->status)())->toMatchArray(['status' => 'active', 'overdue' => null]);

    // 1 June: the next month is billed as usual.
    $this->clock->setTo('2027-06-01 09:00:00');
    ($this->routines)();
    ($this->logIn)()->assertNoContent();
    $this->getJson('/api/v1/subscription/invoices')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.period_starts_on', '2027-06-01')->assertJsonPath('data.1.state', 'paid');
});
