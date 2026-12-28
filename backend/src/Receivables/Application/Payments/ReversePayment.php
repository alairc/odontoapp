<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Payments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Receivables\Application\Accounts\AccountsDesk;
use OdontoApp\Receivables\Application\Accounts\InstallmentsView;
use OdontoApp\Receivables\Contracts\Permissions;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Domain\ValueObject\PaymentReversal;
use OdontoApp\Receivables\Domain\ValueObject\ReversalReason;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Reverses a whole payment, with payments.manage and a reason (RN-FIN-009,
 * RN-FIN-014). The payment stays, marked; it goes out as
 * receivables.installment_payment_reversed.v1 (RN-FIN-015) and into the
 * audit, with the reason.
 *
 * @phpstan-import-type AccountData from InstallmentsView
 */
#[RequiresPermission(Permissions::PAYMENTS_MANAGE)]
final readonly class ReversePayment
{
    public function __construct(
        private Authorizer $authorizer,
        private AccountsDesk $desk,
        private PlanAccountRepository $accounts,
        private PaymentEvents $paymentEvents,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AccountData
     *
     * @throws DomainException FORBIDDEN, PLAN_INSTALLMENTS_NOT_FOUND, PAYMENT_NOT_FOUND, PAYMENT_ALREADY_REVERSED, VERSION_CONFLICT or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $planId, Uuid $paymentId, ?string $reason): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PAYMENTS_MANAGE));

        return $this->transactions->transactional(function () use ($actor, $planId, $paymentId, $reason): array {
            $account = $this->desk->get($planId);

            $violations = new Violations;
            $text = $violations->collect('reason', static fn (): ReversalReason => new ReversalReason($reason ?? ''));
            $violations->throwIfAny();

            /** @var ReversalReason $text */
            [$installment, $payment] = $account->reversePayment($paymentId, new PaymentReversal($actor->userId, $this->clock->now(), $text));
            $this->accounts->save($account);

            $this->events->publish($this->paymentEvents->reversed($account, $installment, $payment, $actor->userId));
            $this->audit->record(new AuditEntry('receivables.payment_reversed', 'receivables.payment', $payment->id, $actor->userId, [
                'plan_id' => $account->id()->value,
                'installment_id' => $installment->id->value,
                'installment_number' => $installment->number,
                'amount_cents' => $payment->amount->cents,
                'reason' => $text->value,
            ]));

            return $this->desk->view($account, $actor);
        });
    }
}
