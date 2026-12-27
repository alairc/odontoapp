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

/** The account of an approved plan stored straight through the repository: R$ 300,00 in 3 installments by PIX. */
final class StoredAccount
{
    public static function open(Uuid $clinicId, Uuid $approvedBy, ?Uuid $patientId = null): Uuid
    {
        $clock = app(Clock::class);
        $patient = $patientId ?? AppointmentInput::patient($clinicId);

        return InTenant::run($clinicId, static function () use ($clock, $clinicId, $patient, $approvedBy): Uuid {
            $total = new Money(30000);
            $account = PlanAccount::open(
                Uuid::generate($clock),
                $clinicId,
                $patient,
                $clock->now()->format('Y').'-001',
                $approvedBy,
                $total,
                $clock->today(),
                $approvedBy,
                InstallmentSchedule::propose($total, 3, $clock->today(), PaymentMethod::Pix),
                false,
                static fn (): Uuid => Uuid::generate($clock),
                $clock->now(),
            );
            app(PlanAccountRepository::class)->add($account);

            return $account->id();
        });
    }
}
