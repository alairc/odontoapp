<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Payments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Receivables\Application\Accounts\AccountsDesk;
use OdontoApp\Receivables\Application\Accounts\InstallmentsView;
use OdontoApp\Receivables\Contracts\Permissions;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Records a payment of an installment, with payments.manage (RN-FIN-009):
 * date, method and value (RN-FIN-010); less than the balance leaves it
 * partially paid (RN-FIN-013). It goes out as receivables.installment_paid.v1
 * through the outbox (RN-FIN-015) and into the audit.
 *
 * @phpstan-import-type AccountData from InstallmentsView
 */
#[RequiresPermission(Permissions::PAYMENTS_MANAGE)]
final readonly class RecordPayment
{
    public function __construct(
        private Authorizer $authorizer,
        private AccountsDesk $desk,
        private PlanAccountRepository $accounts,
        private InputDates $dates,
        private PaymentEvents $paymentEvents,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return AccountData
     *
     * @throws DomainException FORBIDDEN, PLAN_INSTALLMENTS_NOT_FOUND, INSTALLMENT_NOT_FOUND, VERSION_CONFLICT or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, Uuid $installmentId, PaymentInput $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PAYMENTS_MANAGE));

        return $this->transactions->transactional(function () use ($actor, $planId, $installmentId, $input): array {
            $account = $this->desk->get($planId);
            $account->installment($installmentId);

            $violations = new Violations;
            $paidOn = $this->dates->read($input->paidOn, 'paid_on', 'Informe a data do pagamento.', $violations);
            $method = $violations->collect('payment_method', static fn (): PaymentMethod => PaymentMethod::fromInput($input->paymentMethod));

            if ($input->amountCents === null) {
                $violations->add(new Violation('PAYMENT_AMOUNT_REQUIRED', 'Informe o valor recebido.', 'amount_cents'));
            }

            $violations->throwIfAny();

            /** @var int $amount checked above */
            $amount = $input->amountCents;
            /** @var \DateTimeImmutable $paidOn */
            /** @var PaymentMethod $method */
            $now = $this->clock->now();
            $payment = new Payment(Uuid::generate($this->clock), new Money($amount), $paidOn, $method, $actor->userId, $now);
            $installment = $account->recordPayment($installmentId, $payment, $this->clock->today());
            $this->accounts->save($account);

            $this->events->publish($this->paymentEvents->paid($account, $installment, $payment));
            $this->audit->record(new AuditEntry('receivables.payment_recorded', 'receivables.payment', $payment->id, $actor->userId, [
                'plan_id' => $account->id()->value,
                'installment_id' => $installment->id->value,
                'installment_number' => $installment->number,
                'amount_cents' => $amount,
                'paid_on' => $paidOn->format('Y-m-d'),
                'payment_method' => $method->value,
            ]));

            return $this->desk->view($account, $actor);
        });
    }
}
