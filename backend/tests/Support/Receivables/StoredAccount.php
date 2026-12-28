<?php

declare(strict_types=1);

namespace Tests\Support\Receivables;

use OdontoApp\Receivables\Domain\Accounts\InstallmentSchedule;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/**
 * The account of an approved plan stored straight through the repository:
 * R$ 300,00 in 3 installments by PIX, approved today; with a down payment,
 * the first one is paid. The plan id is new unless given.
 */
final class StoredAccount
{
    public static function open(Uuid $clinicId, Uuid $approvedBy, ?Uuid $patientId = null, bool $downPayment = false, ?Uuid $planId = null): Uuid
    {
        $clock = app(Clock::class);
        $patient = $patientId ?? AppointmentInput::patient($clinicId);

        return InTenant::run($clinicId, static function () use ($clock, $clinicId, $patient, $approvedBy, $downPayment, $planId): Uuid {
            $total = new Money(30000);
            $account = PlanAccount::open(
                $planId ?? Uuid::generate($clock),
                $clinicId,
                $patient,
                $clock->now()->format('Y').'-001',
                $approvedBy,
                Uuid::generate($clock),
                $total,
                $clock->today(),
                $approvedBy,
                InstallmentSchedule::propose($total, 3, $clock->today(), PaymentMethod::Pix),
                $downPayment,
                static fn (): Uuid => Uuid::generate($clock),
                $clock->now(),
            );
            app(PlanAccountRepository::class)->save($account);

            return $account->id();
        });
    }

    /** The stored account, as the repository reads it. */
    public static function find(Uuid $clinicId, Uuid $planId): PlanAccount
    {
        return InTenant::run($clinicId, static function () use ($planId): PlanAccount {
            $account = app(PlanAccountRepository::class)->find($planId);
            expect($account)->toBeInstanceOf(PlanAccount::class);

            /** @var PlanAccount $account */
            return $account;
        });
    }

    /** The id of an installment of the account, by number. */
    public static function installment(Uuid $clinicId, Uuid $planId, int $number): string
    {
        return self::find($clinicId, $planId)->installments()[$number - 1]->id->value;
    }
}
