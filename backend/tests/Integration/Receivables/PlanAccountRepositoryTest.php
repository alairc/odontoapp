<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Domain\ValueObject\PaymentReversal;
use OdontoApp\Receivables\Domain\ValueObject\ReversalReason;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresPlanAccountRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\Tenancy\InTenant;

/*
 * The accounts are stored under RLS and with the version (TP-3): two people
 * paying the same installment at once cannot pass its balance (RN-FIN-013),
 * and a reversal keeps the payment as it was (RN-FIN-014).
 */

mutates(PostgresPlanAccountRepository::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->plan = StoredAccount::open($this->clinic, $this->maria, downPayment: true);
    $this->payment = fn (int $cents): Payment => new Payment(Uuid::generate($this->clock), new Money($cents), $this->clock->today(), PaymentMethod::Cash, $this->maria, $this->clock->now());
});

test('RN-FIN-013: a payment saved on an account someone else changed first is refused with VERSION_CONFLICT', function (): void {
    InTenant::run($this->clinic, function (): void {
        $repository = app(PlanAccountRepository::class);
        $first = $repository->find($this->plan);
        $second = $repository->find($this->plan);
        $installment = $first->installments()[1]->id;

        $first->recordPayment($installment, ($this->payment)(10000), $this->clock->today());
        $repository->save($first);
        $second->recordPayment($installment, ($this->payment)(10000), $this->clock->today());

        expect(fn () => $repository->save($second))->toThrow(DomainException::class, 'Este registro foi alterado por outra pessoa.');
        expect($repository->find($this->plan)->installments()[1]->paid()->cents)->toBe(10000)
            ->and($repository->find($this->plan)->version())->toBe(2);
    });
});

test('RN-FIN-014: a reversal is stored with who, when and why, and the payment keeps its value, date and method', function (): void {
    InTenant::run($this->clinic, function (): void {
        $repository = app(PlanAccountRepository::class);
        $account = $repository->find($this->plan);
        $payment = $account->installments()[0]->payments[0];
        $this->clock->advance('P2D');

        $account->reversePayment($payment->id, new PaymentReversal($this->maria, $this->clock->now(), new ReversalReason('Cheque devolvido.')));
        $repository->save($account);

        $stored = $repository->find($this->plan)->installments()[0]->payments[0];
        expect($stored->isReversed())->toBeTrue()
            ->and($stored->reversal->by->value)->toBe($this->maria->value)
            ->and($stored->reversal->at->format(DATE_ATOM))->toBe('2026-12-26T12:00:00+00:00')
            ->and($stored->reversal->reason->value)->toBe('Cheque devolvido.')
            ->and($stored->amount->cents)->toBe($payment->amount->cents)
            ->and($stored->paidOn->format('Y-m-d'))->toBe('2026-12-24')
            ->and($stored->method)->toBe(PaymentMethod::Pix)
            ->and($stored->recordedAt->format(DATE_ATOM))->toBe('2026-12-24T12:00:00+00:00');

        $row = DB::table('receivables.payments')->where('payment_id', $payment->id->value)->sole();
        expect($row->reversal_reason)->toBe('Cheque devolvido.')
            ->and((int) $row->amount_cents)->toBe(10000);
    });
});

test('RN-FIN-014: the database refuses a reversal without its reason and a payment is never deleted', function (): void {
    InTenant::run($this->clinic, function (): void {
        $id = app(PlanAccountRepository::class)->find($this->plan)->installments()[0]->payments[0]->id->value;

        expect(fn () => DB::table('receivables.payments')->where('payment_id', $id)->update(['reversed_by' => $this->maria->value, 'reversed_at' => '2026-12-24 12:00:00+00']))
            ->toThrow(QueryException::class, 'payments_reversal_check');
    });

    InTenant::run($this->clinic, function (): void {
        $id = app(PlanAccountRepository::class)->find($this->plan)->installments()[0]->payments[0]->id->value;

        expect(fn () => DB::table('receivables.payments')->where('payment_id', $id)->delete())
            ->toThrow(QueryException::class, 'permission denied');
    });
});

test('RN-FIN-022: the accounts of a patient come by approval date and number, only the clinic\'s', function (): void {
    $patient = StoredAccount::find($this->clinic, $this->plan)->patientId();
    $this->clock->setTo('2026-12-20 09:00:00');
    $earlier = StoredAccount::open($this->clinic, $this->maria, $patient);
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'rafael.couto@outra.example');
    StoredAccount::open($other['clinic'], $other['user']);

    $ids = InTenant::run($this->clinic, fn (): array => array_map(
        static fn ($account): string => $account->id()->value,
        app(PlanAccountRepository::class)->ofPatient($patient),
    ));

    expect($ids)->toBe([$earlier->value, $this->plan->value]);
});
