<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Accounts\AccountAudit;
use OdontoApp\Backoffice\Application\Accounts\AccountDetails;
use OdontoApp\Backoffice\Application\Accounts\AccountListItem;
use OdontoApp\Backoffice\Application\Accounts\ChangeAccountContractor;
use OdontoApp\Backoffice\Application\Accounts\ChangeAccountTitular;
use OdontoApp\Backoffice\Application\Accounts\CreateAccount;
use OdontoApp\Backoffice\Application\Accounts\GetAccount;
use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Application\Accounts\ResendTitularInvitation;
use OdontoApp\Backoffice\Application\Accounts\UpdateAccountProfile;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Application\Session\BackofficeOperatorGate;
use OdontoApp\Clinics\Application\ChangeClinicContractor\ChangeClinicContractor;
use OdontoApp\Clinics\Application\UpdateClinicProfile\UpdateClinicProfile;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Clinics\Infrastructure\Accounts\PostgresClinicAccounts;
use OdontoApp\IdentityAccess\Application\ChangeTitular\ChangeTitular;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitular;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeMailer;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularWelcome;
use OdontoApp\IdentityAccess\Infrastructure\Accounts\PostgresAccountMembers;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresTitularRoster;
use OdontoApp\Notifications\Infrastructure\Delivery\EmailDispatcher;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\InMemoryOperatorSession;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Members;
use Tests\Support\IdentityAccess\RecordingTitularChangeMailer;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The accounts in the backoffice (RN-BKO-020 to RN-BKO-025), through the use
 * cases and on the odonto_backoffice role, as GuardBackofficeHost runs them
 * (T-099): its grants and tenant_isolation are what bound the operator.
 */

mutates(
    CreateAccount::class,
    ListAccounts::class,
    GetAccount::class,
    UpdateAccountProfile::class,
    ChangeAccountContractor::class,
    ResendTitularInvitation::class,
    ChangeAccountTitular::class,
    AccountAudit::class,
    AccountDetails::class,
    AccountListItem::class,
    AuditReason::class,
    BackofficeOperatorGate::class,
    PostgresClinicAccounts::class,
    PostgresAccountMembers::class,
    PostgresTitularRoster::class,
    UpdateClinicProfile::class,
    ChangeClinicContractor::class,
    ChangeTitular::class,
    InviteTitular::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    $this->session = new InMemoryOperatorSession;
    $this->app->instance(OperatorSession::class, $this->session);
    $this->invitations = IdentityInput::mailer();
    $this->notices = RecordingTitularChangeMailer::install();
    BackofficeFlow::enrolled();

    $this->bo = static fn (callable $work): mixed => OnBackofficeRole::run($work);
    /** The account with its titular, who accepted (the acceptance runs in the application, as odonto_app). */
    $this->withTitular = function (?string $document = null, string $email = IdentityInput::TITULAR_EMAIL): array {
        $clinic = AccountInput::create(AccountInput::contractor(['document' => $document ?? ClinicInput::CNPJ]), null, AccountInput::titular(['email' => $email]));
        $titular = IdentityInput::accept($this->invitations->last()->token);

        return ['clinic' => $clinic, 'titular' => $titular];
    };
    $this->backofficeAudit = static fn (): array => array_map(
        static fn (object $row): array => [$row->action, $row->ip, $row->affected_clinic_id, $row->reason],
        // Only the actions on accounts: the login of the operator has no account.
        DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->whereNotNull('affected_clinic_id')
            ->orderBy('occurred_at')->orderByRaw('ctid')->get()->all(),
    );
});

test('RN-BKO-020: the operator creates an account, the titular is invited, and both trails keep it', function (): void {
    $clinic = AccountInput::create();
    $letter = $this->invitations->last();

    $details = ($this->bo)(fn () => app(GetAccount::class)->handle($clinic));
    $audit = InTenant::run($clinic, fn () => DB::table('shared.audit_log')->orderBy('occurred_at')->pluck('actor_id', 'action')->all());
    $operator = DB::connection('pgsql_backoffice')->table('backoffice.operators')->value('operator_id');

    expect($details->account->profile->tradeName)->toBe('Clínica Sorriso')
        ->and($details->account->contractor->document)->toBe('11222333000181')
        ->and($details->titular->state)->toBe(AccountTitular::INVITED)
        ->and($details->titular->email)->toBe(IdentityInput::TITULAR_EMAIL)
        ->and($details->titular->invitationExpiresAt?->format('Y-m-d H:i'))->toBe('2026-12-16 10:00')
        ->and($details->members)->toBe([])
        ->and($details->canInviteTitular())->toBeTrue()
        ->and($details->canChangeTitular())->toBeFalse()
        ->and($letter->email)->toBe(IdentityInput::TITULAR_EMAIL)
        ->and($letter->clinicName)->toBe('Clínica Sorriso')
        ->and($audit)->toEqual(['clinics.clinic_registered' => $operator, 'subscriptions.subscription_started' => $operator, 'identity.invitation_issued' => $operator])
        ->and(($this->backofficeAudit)())->toBe([
            ['backoffice.account_created', AccountInput::IP, $clinic->value, null],
            ['backoffice.account_plan_defined', AccountInput::IP, $clinic->value, null],
            ['backoffice.titular_invited', AccountInput::IP, $clinic->value, null],
        ]);
});

test('RN-BKO-020: a broken titular stops the creation before the account exists, every field at once', function (): void {
    $fields = Violated::fields(fn () => AccountInput::create(null, null, AccountInput::titular(['email' => 'sem-arroba', 'name' => '', 'kind' => 'admin'])));

    expect($fields)->toBe([['EMAIL_INVALID', 'email'], ['PERSON_NAME_REQUIRED', 'name'], ['USER_KIND_INVALID', 'kind']])
        ->and(($this->bo)(fn () => app(ListAccounts::class)->handle('', 1)->total))->toBe(0)
        ->and($this->invitations->letters)->toBe([]);
});

test('RN-IAM-011: an account is not created for a titular whose e-mail already logs in', function (): void {
    ($this->withTitular)();

    $error = Violated::error(fn () => AccountInput::create(AccountInput::contractor(['document' => ClinicInput::OTHER_CNPJ]), null, AccountInput::titular(['email' => 'Maria.Teles@sorriso.example'])));

    expect($error->errorCode)->toBe('EMAIL_IN_USE')
        ->and(($this->bo)(fn () => app(ListAccounts::class)->handle('', 1)->total))->toBe(1);
});

test('RN-ASS-022: a document already in use stops the account, and no invitation goes out', function (): void {
    AccountInput::create();

    $error = Violated::error(fn () => AccountInput::create(null, null, AccountInput::titular(['email' => 'outra@sorriso.example'])));

    expect($error->errorCode)->toBe('CLINIC_DOCUMENT_IN_USE')
        ->and($this->invitations->letters)->toHaveCount(1);
});

test('RN-BKO-020: when the invitation fails after the account was saved, the account stays without titular', function (): void {
    // The e-mail is taken between the check and the invitation (another account accepts it).
    $this->app->instance(AccountMembers::class, new class(app(PostgresAccountMembers::class)) implements AccountMembers
    {
        public function __construct(private PostgresAccountMembers $real) {}

        public function checkTitular(TitularData $titular): void
        {
            $this->real->checkTitular($titular);
        }

        public function inviteTitular(Uuid $clinicId, TitularData $titular, ?TitularWelcome $welcome = null): bool
        {
            throw DomainException::conflict('EMAIL_IN_USE', 'Este e-mail já é usado em outra conta.');
        }

        public function changeTitular(Uuid $clinicId, Uuid $newTitular, string $reason): void {}

        public function titulars(array $clinicIds): array
        {
            return $this->real->titulars($clinicIds);
        }

        public function clinicsByTitularEmail(string $term): array
        {
            return $this->real->clinicsByTitularEmail($term);
        }

        public function members(Uuid $clinicId): array
        {
            return $this->real->members($clinicId);
        }
    });

    $plan = PlanInput::any()->value;
    $created = ($this->bo)(fn () => app(CreateAccount::class)->handle(AccountInput::contractor(), AccountInput::profile(), AccountInput::titular(), $plan, AccountInput::IP));
    $this->app->forgetInstance(AccountMembers::class);

    expect($created->invitationFailure?->errorCode)->toBe('EMAIL_IN_USE')
        ->and(($this->bo)(fn () => app(GetAccount::class)->handle($created->clinicId))->titular->state)->toBe(AccountTitular::NONE)
        ->and(array_column(($this->backofficeAudit)(), 0))->toBe(['backoffice.account_created', 'backoffice.account_plan_defined']);
});

test('RN-NOT-006: when the e-mail does not go out, the account and the invitation stay, and the operator is told', function (): void {
    $this->invitations->works = false;
    $planId = PlanInput::any()->value;
    $created = ($this->bo)(fn () => app(CreateAccount::class)->handle(AccountInput::contractor(), AccountInput::profile(), AccountInput::titular(), $planId, AccountInput::IP));

    expect($created->invitationFailure)->toBeNull()
        ->and($created->emailed)->toBeFalse()
        ->and(($this->bo)(fn () => app(GetAccount::class)->handle($created->clinicId))->titular->state)->toBe(AccountTitular::INVITED)
        ->and(($this->bo)(fn () => app(ResendTitularInvitation::class)->handle($created->clinicId, AccountInput::titular(), AccountInput::IP)))->toBeFalse();

    $this->invitations->works = true;
    expect(($this->bo)(fn () => app(ResendTitularInvitation::class)->handle($created->clinicId, AccountInput::titular(), AccountInput::IP)))->toBeTrue();
});

test('RN-NOT-001: the change of titular records the two e-mails with it, even with the mail server down', function (): void {
    $this->app->forgetInstance(TitularChangeMailer::class);
    ['clinic' => $clinic, 'titular' => $maria] = ($this->withTitular)();
    $rui = IdentityInput::professionalOf($clinic, $maria);
    $server = BrokenMailServer::install();
    $waiting = fn (): array => DB::connection(EmailDispatcher::CONNECTION)->table('notifications.email_notices')->where('status', 'pending')->orderBy('recipient_email')->pluck('recipient_email')->all();

    ($this->bo)(fn () => app(ChangeAccountTitular::class)->handle($clinic, $rui, 'Pedido da clínica', AccountInput::IP));
    app(EmailDispatcher::class)->sendDue(50);
    expect($waiting())->toBe([IdentityInput::TITULAR_EMAIL, 'rui.dentista@sorriso.example']);

    $server->down = false;
    $this->clock->advance('PT5M');

    expect(app(EmailDispatcher::class)->sendDue(50))->toBe(2)->and($waiting())->toBe([]);
});

test('RN-BKO-021: the list searches by name, by the document typed and by the e-mail of the titular, 25 a page', function (): void {
    ($this->withTitular)();
    AccountInput::create(
        AccountInput::contractor(['type' => 'individual', 'legalName' => 'Ana Maria Exemplo', 'document' => ClinicInput::CPF, 'municipalRegistration' => null]),
        AccountInput::profile(['tradeName' => 'Consultório Ana Maria']),
        AccountInput::titular(['email' => 'ana.maria@consultorio.example', 'name' => 'Ana Maria Exemplo']),
    );
    $search = fn (string $term): array => array_map(
        static fn (AccountListItem $item): string => $item->tradeName,
        ($this->bo)(fn () => app(ListAccounts::class)->handle($term, 1))->items,
    );

    expect($search(''))->toBe(['Clínica Sorriso', 'Consultório Ana Maria'])
        ->and($search('sorriso'))->toBe(['Clínica Sorriso'])
        ->and($search('ANA MARIA EXEMPLO'))->toBe(['Consultório Ana Maria'])
        ->and($search('529.982'))->toBe(['Consultório Ana Maria'])
        ->and($search('11.222.333/0001'))->toBe(['Clínica Sorriso'])
        ->and($search('222333'))->toBe([])
        ->and($search('maria.teles@'))->toBe(['Clínica Sorriso'])
        ->and($search('@consultorio.example'))->toBe(['Consultório Ana Maria'])
        ->and($search('ninguem@nada.example'))->toBe([])
        ->and($search('100%'))->toBe([])
        ->and($search('_'))->toBe([]);
});

test('RN-BKO-021: each line shows the titular, its state and the number of users', function (): void {
    ($this->withTitular)();
    AccountInput::create(AccountInput::contractor(['type' => 'individual', 'legalName' => 'Ana Maria Exemplo', 'document' => ClinicInput::CPF, 'municipalRegistration' => null]), AccountInput::profile(['tradeName' => 'Vencida Odonto']), AccountInput::titular(['email' => 'vencida@odonto.example']));
    $this->clock->advance('PT72H');
    // The link is valid for 72 hours, not one second more (RN-IAM-010).
    AccountInput::create(AccountInput::contractor(['document' => ClinicInput::OTHER_CNPJ]), AccountInput::profile(['tradeName' => 'Odonto Convidada']), AccountInput::titular(['email' => 'convidada@odonto.example']));
    ClinicInput::register(ClinicInput::company(['document' => ClinicInput::cnpj(99), 'tradeName' => 'Zeta sem convite']));

    $list = ($this->bo)(fn () => app(ListAccounts::class)->handle('', 1));
    $lines = array_map(static fn (AccountListItem $item): array => [$item->tradeName, $item->titularState, $item->titularEmail, $item->usersCount], $list->items);

    expect($list->total)->toBe(4)
        ->and($list->perPage)->toBe(25)
        ->and($lines)->toBe([
            ['Clínica Sorriso', AccountTitular::ACTIVE, IdentityInput::TITULAR_EMAIL, 1],
            ['Odonto Convidada', AccountTitular::INVITED, 'convidada@odonto.example', 0],
            ['Vencida Odonto', AccountTitular::EXPIRED, 'vencida@odonto.example', 0],
            ['Zeta sem convite', AccountTitular::NONE, null, 0],
        ]);
});

test('RN-BKO-021: the list pages by 25, ordered by trade name', function (): void {
    for ($i = 1; $i <= 26; $i++) {
        ClinicInput::register(ClinicInput::company([
            'document' => ClinicInput::cnpj($i),
            'tradeName' => sprintf('Clínica %02d', $i),
        ]));
    }

    $first = ($this->bo)(fn () => app(ListAccounts::class)->handle('', 1));
    $second = ($this->bo)(fn () => app(ListAccounts::class)->handle('', 2));

    expect($first->total)->toBe(26)
        ->and($first->items)->toHaveCount(25)
        ->and($first->items[0]->tradeName)->toBe('Clínica 01')
        ->and($second->items)->toHaveCount(1)
        ->and($second->items[0]->tradeName)->toBe('Clínica 26')
        ->and(($this->bo)(fn () => app(ListAccounts::class)->handle('', 0))->page)->toBe(1);
});

test('RN-BKO-022: the operator edits the profile, time zone included, audited in both trails', function (): void {
    $clinic = AccountInput::create();
    $other = ClinicInput::address(['street' => 'Rua Nova', 'number' => '7', 'complement' => null]);

    ($this->bo)(fn () => app(UpdateAccountProfile::class)->handle($clinic, AccountInput::profile([
        'tradeName' => 'Sorriso Maria Teles',
        'commercialAddress' => $other,
        'timeZone' => 'America/Manaus',
    ]), AccountInput::IP));

    $account = ($this->bo)(fn () => app(GetAccount::class)->handle($clinic))->account;
    $audit = InTenant::run($clinic, fn () => DB::table('shared.audit_log')->where('action', 'clinics.profile_updated')->count());

    expect($account->profile->tradeName)->toBe('Sorriso Maria Teles')
        ->and($account->profile->timeZone)->toBe('America/Manaus')
        ->and($account->profile->commercialAddress['street'])->toBe('Rua Nova')
        ->and($account->contractor->document)->toBe('11222333000181')
        ->and($account->version)->toBe(2)
        ->and($audit)->toBe(1)
        ->and(array_column(($this->backofficeAudit)(), 0))->toContain('backoffice.account_profile_updated');
});

test('RN-GER-008: a broken profile reports every field, the address parts by their path', function (): void {
    $clinic = AccountInput::create();

    $fields = Violated::fields(fn () => ($this->bo)(fn () => app(UpdateAccountProfile::class)->handle($clinic, AccountInput::profile([
        'tradeName' => '',
        'fiscalAddress' => ClinicInput::address(['cep' => '123']),
        'timeZone' => 'Lua/Base',
    ]), AccountInput::IP)));

    expect(array_column($fields, 1))->toBe(['trade_name', 'fiscal_address.cep', 'time_zone']);
});

test('RN-BKO-016: changing the contractor needs a reason and a second factor of the last 15 minutes', function (): void {
    $clinic = AccountInput::create();
    $individual = AccountInput::contractor(['type' => 'individual', 'legalName' => 'Maria Teles', 'document' => ClinicInput::CPF, 'municipalRegistration' => null]);
    $change = fn (string $reason) => ($this->bo)(fn () => app(ChangeAccountContractor::class)->handle($clinic, $individual, $reason, AccountInput::IP));

    expect(Violated::error(fn () => $change('  '))->errorCode)->toBe('REASON_REQUIRED')
        ->and(Violated::error(fn () => $change(str_repeat('a', 501)))->errorCode)->toBe('REASON_TOO_LONG');

    $this->clock->advance('PT15M1S');
    $late = Violated::error(fn () => $change('Abriu empresa'));
    expect($late->errorCode)->toBe('STEP_UP_REQUIRED')
        ->and($late->kind)->toBe(ErrorKind::NotAllowed);

    $this->clock->setTo(Operators::NOW);
    $change('A dentista passou a atender como pessoa física.');
    $account = ($this->bo)(fn () => app(GetAccount::class)->handle($clinic))->account;
    $tenantAudit = InTenant::run($clinic, fn () => DB::table('shared.audit_log')->where('action', 'clinics.contractor_changed')->value('metadata'));

    expect($account->contractor->type)->toBe('individual')
        ->and($account->contractor->document)->toBe('52998224725')
        ->and(json_decode($tenantAudit, true))->toEqual(['from_type' => 'company', 'to_type' => 'individual', 'reason' => 'A dentista passou a atender como pessoa física.'])
        ->and(($this->backofficeAudit)()[3])->toBe(['backoffice.account_contractor_changed', AccountInput::IP, $clinic->value, 'A dentista passou a atender como pessoa física.']);
});

test('RN-ASS-022: the new document of the contractor is one per platform too', function (): void {
    AccountInput::create();
    $other = AccountInput::create(AccountInput::contractor(['document' => ClinicInput::OTHER_CNPJ]), null, AccountInput::titular(['email' => 'outra@sorriso.example']));

    $error = Violated::error(fn () => ($this->bo)(fn () => app(ChangeAccountContractor::class)->handle($other, AccountInput::contractor(), 'Troca de CNPJ', AccountInput::IP)));

    expect($error->errorCode)->toBe('CLINIC_DOCUMENT_IN_USE')
        ->and($error->kind)->toBe(ErrorKind::Conflict);
});

test('RN-BKO-021: the invitation of the titular is sent again, corrected, and the earlier link stops working', function (): void {
    $clinic = AccountInput::create();
    $first = $this->invitations->last()->token;

    ($this->bo)(fn () => app(ResendTitularInvitation::class)->handle($clinic, AccountInput::titular(['email' => 'maria.correta@sorriso.example']), AccountInput::IP));
    $second = $this->invitations->last();

    expect($second->email)->toBe('maria.correta@sorriso.example')
        ->and(Violated::error(fn () => IdentityInput::accept($first))->errorCode)->toBe('INVITATION_REVOKED')
        ->and(($this->bo)(fn () => app(GetAccount::class)->handle($clinic))->titular->email)->toBe('maria.correta@sorriso.example');

    IdentityInput::accept($second->token);

    $error = Violated::error(fn () => ($this->bo)(fn () => app(ResendTitularInvitation::class)->handle($clinic, AccountInput::titular(['email' => 'mais.uma@sorriso.example']), AccountInput::IP)));
    expect($error->errorCode)->toBe('TITULAR_ALREADY_EXISTS')
        ->and(($this->bo)(fn () => app(GetAccount::class)->handle($clinic))->canInviteTitular())->toBeFalse();
});

test('RN-BKO-025: the titular passes to another user; the old one keeps every permission; both are told', function (): void {
    ['clinic' => $clinic, 'titular' => $maria] = ($this->withTitular)();
    $rui = IdentityInput::professionalOf($clinic, $maria);
    $reason = 'A Dra. Maria vendeu a clínica ao Dr. Rui.';

    ($this->bo)(fn () => app(ChangeAccountTitular::class)->handle($clinic, $rui, $reason, AccountInput::IP));

    $details = ($this->bo)(fn () => app(GetAccount::class)->handle($clinic));
    $granted = InTenant::run($clinic, fn () => app(PermissionStore::class)->grantedTo($maria));
    $notice = $this->notices->notices[0];
    $tenantAudit = InTenant::run($clinic, fn () => DB::table('shared.audit_log')->where('action', 'identity.titular_changed')->first());

    expect($details->titular->email)->toBe('rui.dentista@sorriso.example')
        ->and(array_map(static fn ($member): array => [$member->email, $member->isTitular], $details->members))->toBe([
            ['rui.dentista@sorriso.example', true],
            [IdentityInput::TITULAR_EMAIL, false],
        ])
        ->and($granted)->toEqualCanonicalizing(Members::catalog()->keys())
        ->and($this->notices->notices)->toHaveCount(1)
        ->and($notice->clinicName)->toBe('Clínica Sorriso')
        ->and($notice->previous->email)->toBe(IdentityInput::TITULAR_EMAIL)
        ->and($notice->next->email)->toBe('rui.dentista@sorriso.example')
        ->and($tenantAudit->subject_id)->toBe($rui->value)
        ->and(json_decode($tenantAudit->metadata, true))->toEqual(['previous_titular' => $maria->value, 'reason' => $reason])
        ->and(($this->backofficeAudit)()[3])->toBe(['backoffice.titular_changed', AccountInput::IP, $clinic->value, $reason]);
});

test('RN-BKO-025: the titular changes only to another user of the same account, of an account with titular', function (): void {
    ['clinic' => $clinic, 'titular' => $maria] = ($this->withTitular)();
    $other = ($this->withTitular)(ClinicInput::OTHER_CNPJ, 'dono@outra.example');
    $pending = AccountInput::create(AccountInput::contractor(['type' => 'individual', 'legalName' => 'Ana Maria Exemplo', 'document' => ClinicInput::CPF, 'municipalRegistration' => null]), null, AccountInput::titular(['email' => 'ana@exemplo.example']));
    $change = fn (Uuid $account, Uuid $user) => Violated::error(fn () => ($this->bo)(fn () => app(ChangeAccountTitular::class)->handle($account, $user, 'Pedido da clínica', AccountInput::IP)));

    $foreign = $change($clinic, $other['titular']);
    $same = $change($clinic, $maria);
    $none = $change($pending, $maria);
    $missing = $change(new Uuid('01936a00-0000-7000-8000-0000000000ff'), $maria);

    expect([$foreign->errorCode, $foreign->kind])->toBe(['USER_NOT_FOUND', ErrorKind::NotFound])
        ->and([$same->errorCode, $same->kind])->toBe(['TITULAR_UNCHANGED', ErrorKind::BusinessRule])
        ->and([$none->errorCode, $none->kind])->toBe(['USER_NOT_FOUND', ErrorKind::NotFound])
        ->and([$missing->errorCode, $missing->kind])->toBe(['CLINIC_NOT_FOUND', ErrorKind::NotFound])
        ->and($this->notices->notices)->toBe([]);
});

test('RN-BKO-016: changing the titular needs a reason and a recent second factor', function (): void {
    ['clinic' => $clinic, 'titular' => $maria] = ($this->withTitular)();
    $rui = IdentityInput::professionalOf($clinic, $maria);
    $change = fn (string $reason) => Violated::error(fn () => ($this->bo)(fn () => app(ChangeAccountTitular::class)->handle($clinic, $rui, $reason, AccountInput::IP)));

    expect($change('')->errorCode)->toBe('REASON_REQUIRED');

    $this->clock->advance('PT16M');

    expect($change('Venda da clínica')->errorCode)->toBe('STEP_UP_REQUIRED')
        ->and(($this->bo)(fn () => app(GetAccount::class)->handle($clinic))->titular->email)->toBe(IdentityInput::TITULAR_EMAIL);
});

test('T-099: without an operator in the session no account use case runs', function (string $useCase): void {
    $clinic = AccountInput::create();
    $this->session->end();

    $calls = [
        ListAccounts::class => fn () => app(ListAccounts::class)->handle('', 1),
        GetAccount::class => fn () => app(GetAccount::class)->handle($clinic),
        CreateAccount::class => fn () => app(CreateAccount::class)->handle(AccountInput::contractor(['document' => ClinicInput::OTHER_CNPJ]), AccountInput::profile(), AccountInput::titular(['email' => 'x@y.example']), PlanInput::any()->value, AccountInput::IP),
        UpdateAccountProfile::class => fn () => app(UpdateAccountProfile::class)->handle($clinic, AccountInput::profile(), AccountInput::IP),
        ChangeAccountContractor::class => fn () => app(ChangeAccountContractor::class)->handle($clinic, AccountInput::contractor(), 'x', AccountInput::IP),
        ResendTitularInvitation::class => fn () => app(ResendTitularInvitation::class)->handle($clinic, AccountInput::titular(), AccountInput::IP),
        ChangeAccountTitular::class => fn () => app(ChangeAccountTitular::class)->handle($clinic, $clinic, 'x', AccountInput::IP),
        ClinicAccounts::class => fn () => app(ClinicAccounts::class)->updateProfile($clinic, AccountInput::profile()),
    ];

    $error = Violated::error(fn () => ($this->bo)($calls[$useCase]));

    expect($error->errorCode)->toBe('OPERATOR_REQUIRED')
        ->and($error->kind)->toBe(ErrorKind::NotAllowed);
})->with([
    ListAccounts::class,
    GetAccount::class,
    CreateAccount::class,
    UpdateAccountProfile::class,
    ChangeAccountContractor::class,
    ResendTitularInvitation::class,
    ChangeAccountTitular::class,
    ClinicAccounts::class,
]);

test('T-100: from the application (odonto_app) the views across accounts cannot be read', function (string $view): void {
    AccountInput::create();

    expect(fn () => DB::table($view)->count())->toThrow(QueryException::class, 'permission denied');
})->with([PostgresClinicAccounts::VIEW, PostgresAccountMembers::VIEW]);

test('T-101: odonto_backoffice never reads the password of a user nor the outbox', function (string $sql): void {
    ($this->withTitular)();

    expect(fn () => DB::connection('pgsql_backoffice')->select($sql))->toThrow(QueryException::class, 'permission denied');
})->with([
    'select password_hash from identity.users',
    'select * from identity.users',
    'select * from shared.outbox_messages',
    'select * from shared.audit_log',
]);
