<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OdontoApp\Notifications\Contracts\EmailNotice;
use OdontoApp\Notifications\Contracts\EmailNotices;
use OdontoApp\Notifications\Contracts\PlatformEmailNotices;
use OdontoApp\Notifications\Infrastructure\Delivery\EmailDispatcher;
use OdontoApp\Notifications\Infrastructure\Delivery\PurgeNoticesCommand;
use OdontoApp\Notifications\Infrastructure\Delivery\SendDueEmails;
use OdontoApp\Notifications\Infrastructure\Persistence\PostgresEmailNotices;
use OdontoApp\Notifications\Infrastructure\Persistence\PostgresPlatformEmailNotices;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Mail\PlainTextMail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Support\Mail\BrokenMailServer;

mutates(PostgresEmailNotices::class, PostgresPlatformEmailNotices::class, EmailDispatcher::class, SendDueEmails::class, PurgeNoticesCommand::class, PlainTextMail::class);

/*
 * ADR-0012: the notice is recorded with its cause and sent by the notifications
 * queue. The rows are read as odonto_system: the application only inserts.
 */

const NOTICE_CLINIC_A = '01936a00-0000-7000-8000-00000000000a';
const NOTICE_CLINIC_B = '01936a00-0000-7000-8000-00000000000b';

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-30 09:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->server = BrokenMailServer::install();
    $this->server->down = false;

    $this->queue = function (string $key = 'aviso:1', string $clinic = NOTICE_CLINIC_A, string $email = 'maria.teles@sorriso.example'): void {
        app(TenantContext::class)->run(new Tenant(new Uuid($clinic), new DateTimeZone('America/Sao_Paulo')), static function () use ($key, $email): void {
            app(EmailNotices::class)->queue(new EmailNotice('testing.something_happened', $key, $email, 'Maria Teles', 'Um aviso', 'Olá, Maria.'));
        });
    };
    $this->rows = static fn (): Collection => DB::connection(EmailDispatcher::CONNECTION)->table(PostgresEmailNotices::TABLE)->orderBy('created_at')->orderBy('dedupe_key')->get();
    $this->send = static fn (): int => app(EmailDispatcher::class)->sendDue(50);
});

test('RN-NOT-001: a notice is recorded waiting and goes out in the next run, in plain text, once', function (): void {
    ($this->queue)();

    expect($this->server->attempts)->toBe(0)
        ->and(($this->rows)()->sole())->toMatchObject([
            'clinic_id' => NOTICE_CLINIC_A, 'type' => 'testing.something_happened', 'dedupe_key' => 'aviso:1',
            'recipient_email' => 'maria.teles@sorriso.example', 'status' => 'pending', 'attempts' => 0,
        ]);

    dispatch_sync(new SendDueEmails);
    dispatch_sync(new SendDueEmails);

    expect($this->server->taken)->toHaveCount(1)
        ->and($this->server->taken[0]->getTo()[0]->getAddress())->toBe('maria.teles@sorriso.example')
        ->and($this->server->taken[0]->getTo()[0]->getName())->toBe('Maria Teles')
        ->and($this->server->taken[0]->getSubject())->toBe('Um aviso')
        ->and($this->server->taken[0]->getTextBody())->toBe('Olá, Maria.')
        ->and($this->server->taken[0]->getHtmlBody())->toBeNull();
});

test('RN-NOT-001: when the transaction of the cause rolls back, there is no notice', function (): void {
    try {
        app(TransactionManager::class)->transactional(function (): void {
            ($this->queue)();
            throw new RuntimeException('desfeita');
        });
    } catch (RuntimeException) {
    }

    expect(($this->rows)())->toBeEmpty();
});

test('RN-NOT-004: the same key in an account records one notice; another account has its own', function (): void {
    ($this->queue)('fatura:1');
    ($this->queue)('fatura:1', email: 'outra@sorriso.example');
    ($this->queue)('fatura:2');
    ($this->queue)('fatura:1', NOTICE_CLINIC_B, 'ana@vivo.example');

    expect(($this->rows)()->map(static fn ($row): array => [$row->clinic_id, $row->dedupe_key, $row->recipient_email])->all())->toEqualCanonicalizing([
        [NOTICE_CLINIC_A, 'fatura:1', 'maria.teles@sorriso.example'],
        [NOTICE_CLINIC_A, 'fatura:2', 'maria.teles@sorriso.example'],
        [NOTICE_CLINIC_B, 'fatura:1', 'ana@vivo.example'],
    ])->and(($this->send)())->toBe(3);

    // Already sent, the key still counts.
    ($this->queue)('fatura:1');
    expect(($this->send)())->toBe(0)->and(($this->rows)())->toHaveCount(3);
});

test('RN-NOT-003: a notice refused by the server is tried five times in six hours, then fails', function (): void {
    $this->server->down = true;
    ($this->queue)();

    $attempts = [];
    for ($minute = 0; $minute <= 480; $minute += 5) {
        $before = $this->server->attempts;
        ($this->send)();
        if ($this->server->attempts > $before) {
            $attempts[] = $minute;
        }
        $this->clock->advance('PT5M');
    }

    expect($attempts)->toBe([0, 5, 30, 120, 360])
        ->and(($this->rows)()->sole())->toMatchObject(['status' => 'failed', 'attempts' => 5, 'next_attempt_at' => null]);
});

test('RN-NOT-003: a notice that failed goes out when the server is back', function (): void {
    $this->server->down = true;
    ($this->queue)();
    ($this->send)();

    $this->server->down = false;
    expect(($this->send)())->toBe(0);

    $this->clock->advance('PT5M');
    expect(($this->send)())->toBe(1)
        ->and(($this->rows)()->sole())->toMatchObject(['status' => 'sent', 'attempts' => 2]);
});

test('RN-NOT-003: the run stops at the first failure and at its limit; the oldest goes first', function (): void {
    foreach (['primeira', 'segunda', 'terceira'] as $name) {
        ($this->queue)($name, email: "{$name}@sorriso.example");
        $this->clock->advance('PT1S');
    }

    $this->server->down = true;
    ($this->send)();
    expect($this->server->attempts)->toBe(1);

    $this->server->down = false;
    expect(app(EmailDispatcher::class)->sendDue(1))->toBe(1)
        ->and($this->server->taken[0]->getTo()[0]->getAddress())->toBe('segunda@sorriso.example')
        ->and(($this->send)())->toBe(1);
});

test('RN-NOT-005: the name, the subject and the text are erased when the notice is sent or fails for good', function (bool $down): void {
    $this->server->down = $down;
    ($this->queue)();
    expect(($this->rows)()->sole()->body)->toBe('Olá, Maria.');

    foreach (['PT0S', 'PT5M', 'PT25M', 'PT90M', 'PT4H'] as $wait) {
        $this->clock->advance($wait);
        ($this->send)();
    }

    $row = ($this->rows)()->sole();
    expect($row)->toMatchObject(['status' => $down ? 'failed' : 'sent', 'recipient_name' => null, 'subject' => null, 'body' => null])
        ->and($row->finished_at)->not->toBeNull();
})->with(['sent' => [false], 'failed' => [true]]);

test('RN-NOT-005: the records are deleted 180 days after they were created, never one still waiting', function (): void {
    ($this->queue)('enviado');
    ($this->send)();
    $this->clock->advance('P1D');
    ($this->queue)('mais novo');
    ($this->send)();
    $this->clock->advance('P179D');

    expect(app(EmailDispatcher::class)->purge())->toBe(0);

    $this->clock->advance('PT1S');
    ($this->queue)('esperando');
    Artisan::call('notifications:purge');
    expect(Artisan::output())->toContain('1 registro(s) apagado(s)')
        ->and(($this->rows)()->pluck('dedupe_key')->all())->toBe(['mais novo', 'esperando']);

    $this->clock->advance('P365D');
    expect(app(EmailDispatcher::class)->purge())->toBe(1)
        ->and(($this->rows)()->pluck('dedupe_key')->all())->toBe(['esperando']);
});

test('RN-NOT-006: a failure is logged by kind and class, without the address nor the text', function (): void {
    Log::shouldReceive('warning')->once()->with('mail.not_sent', ['kind' => 'testing.kind', 'error' => TransportException::class]);
    $this->server->down = true;

    $mail = new PlainTextMail(app('mailer'), Log::getFacadeRoot());

    expect($mail->send('testing.kind', 'maria.teles@sorriso.example', 'Maria', 'Assunto', 'segredo'))->toBeFalse();
});

test('RN-NOT-006: an address the mail library refuses is a failure, not an error', function (): void {
    expect(app(PlainTextMail::class)->send('testing.kind', 'sem arroba', 'Maria', 'Assunto', 'Texto'))->toBeFalse()
        ->and($this->server->attempts)->toBe(0);
});

test('ADR-0012: a notice without an account has its own table, goes out in the same run and is kept 90 days (RN-ASS-032)', function (): void {
    $platform = static fn (string $key): mixed => app(PlatformEmailNotices::class)->queue(new EmailNotice('testing.platform', $key, 'rafael.couto@vivo.example', 'Rafael Couto', 'Sem conta', 'Olá, Rafael.'));
    $rows = static fn (): Collection => DB::connection(EmailDispatcher::CONNECTION)->table(PostgresPlatformEmailNotices::TABLE)->get();
    $platform('cadastro:1');
    $platform('cadastro:1');
    ($this->queue)();

    expect($rows())->toHaveCount(1)
        ->and(app(EmailDispatcher::class)->sendDue(1))->toBe(1)
        ->and(app(EmailDispatcher::class)->sendDue(50))->toBe(1)
        ->and($this->server->taken[1]->getTo()[0]->getAddress())->toBe('rafael.couto@vivo.example')
        ->and($rows()->sole())->toMatchObject(['status' => 'sent', 'recipient_name' => null, 'body' => null]);

    $this->clock->advance('P90D');
    expect(app(EmailDispatcher::class)->purge())->toBe(0);
    $this->clock->advance('PT1S');
    expect(app(EmailDispatcher::class)->purge())->toBe(1)->and($rows())->toBeEmpty()->and(($this->rows)())->toHaveCount(1);
});

test('RN-NOT-003: a failure in the notices of the accounts stops the run before the ones without an account', function (): void {
    app(PlatformEmailNotices::class)->queue(new EmailNotice('testing.platform', 'cadastro:1', 'rafael.couto@vivo.example', 'Rafael Couto', 'Sem conta', 'Olá, Rafael.'));
    ($this->queue)();
    $this->server->down = true;

    expect(($this->send)())->toBe(0)->and($this->server->attempts)->toBe(1);
});

test('ADR-0012: the application and the backoffice only insert notices; odonto_system reads, marks and deletes', function (string $table): void {
    $can = static fn (string $role): array => array_values(array_filter(
        ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE'],
        static fn (string $privilege): bool => DB::scalar('select has_table_privilege(?, ?, ?)', [$role, $table, $privilege]),
    ));

    expect($can('odonto_app'))->toBe(['INSERT'])
        ->and($can('odonto_backoffice'))->toBe(['INSERT'])
        ->and($can('odonto_system'))->toBe(['SELECT', 'UPDATE', 'DELETE']);
})->with([PostgresEmailNotices::TABLE, PostgresPlatformEmailNotices::TABLE]);

test('ADR-0012: the sending runs every ten seconds on the notifications queue, one at a time, and the purge once a day', function (): void {
    $events = collect(app(Schedule::class)->events());
    $sending = $events->first(static fn ($event): bool => $event->description === SendDueEmails::class);
    $purge = $events->first(static fn ($event): bool => str_contains((string) $event->command, 'notifications:purge'));
    $job = new SendDueEmails;

    expect($sending?->repeatSeconds)->toBe(10)
        ->and($purge?->expression)->toBe('0 6 * * *')
        ->and($job->queue)->toBe('notifications')
        ->and($job->uniqueFor)->toBeGreaterThan(60);
});
