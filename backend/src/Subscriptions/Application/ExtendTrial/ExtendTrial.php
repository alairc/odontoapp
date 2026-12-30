<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ExtendTrial;

use DateTimeImmutable;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;

/** Gives an account more days of trial, with a reason (RN-ASS-043). */
#[RequiresOperator]
final readonly class ExtendTrial
{
    public function __construct(
        private ClinicDirectory $directory,
        private SubscriptionRepository $subscriptions,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @param  string  $endsOn  the new last day, Y-m-d
     *
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, TRIAL_END_INVALID, CLINIC_NOT_FOUND,
     *                         SUBSCRIPTION_NOT_FOUND, TRIAL_ENDED, TRIAL_END_NOT_LATER or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, string $endsOn, string $reason): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);
        $day = self::day($endsOn);
        $timeZone = ($this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.'))->timeZone;

        $this->tenant->run(
            new Tenant($clinicId, $timeZone),
            fn () => $this->transactions->transactional(function () use ($day, $timeZone, $operator, $reason): void {
                $subscription = $this->subscriptions->get();
                $from = $subscription->trial()->endsOn;
                $subscription->extendTrial($day, $this->clock->inTimeZone($timeZone)->now());
                $this->subscriptions->save($subscription);

                $this->audit->record(new AuditEntry('subscriptions.trial_extended', 'subscriptions.subscription', $subscription->id(), $operator, [
                    'from' => $from->format('Y-m-d'),
                    'to' => $day->format('Y-m-d'),
                    'reason' => $reason,
                ]));
            }),
        );
    }

    private static function day(string $value): DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($day === false || $day->format('Y-m-d') !== $value) {
            throw DomainException::businessRule('TRIAL_END_INVALID', 'Informe a nova data de fim do teste.', new Violation('TRIAL_END_INVALID', 'Informe a nova data de fim do teste.', 'trial_ends_on'));
        }

        return $day;
    }
}
