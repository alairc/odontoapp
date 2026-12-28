<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Payments;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Receivables\Application\Accounts\AccountsDesk;
use OdontoApp\Receivables\Application\Accounts\InstallmentsView;
use OdontoApp\Receivables\Contracts\Permissions;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Changes the due date and the expected method of an installment not paid,
 * with payments.manage, into the audit (RN-FIN-007). The value only changes
 * by amendment (RN-PLA-033).
 *
 * @phpstan-import-type AccountData from InstallmentsView
 */
#[RequiresPermission(Permissions::PAYMENTS_MANAGE)]
final readonly class RescheduleInstallment
{
    public function __construct(
        private Authorizer $authorizer,
        private AccountsDesk $desk,
        private PlanAccountRepository $accounts,
        private InputDates $dates,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @return AccountData
     *
     * @throws DomainException FORBIDDEN, PLAN_INSTALLMENTS_NOT_FOUND, INSTALLMENT_NOT_FOUND, VERSION_CONFLICT, INSTALLMENT_ALREADY_PAID or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $planId, Uuid $installmentId, RescheduleInput $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PAYMENTS_MANAGE));

        return $this->transactions->transactional(function () use ($actor, $planId, $installmentId, $input): array {
            $account = $this->desk->get($planId);
            $before = $account->installment($installmentId)->line;

            $violations = new Violations;
            $dueDate = $input->dueDate === null
                ? $before->dueDate
                : $this->dates->read($input->dueDate, 'due_date', 'Informe o vencimento.', $violations);
            $method = $input->paymentMethod === null
                ? $before->method
                : $violations->collect('payment_method', static fn (): PaymentMethod => PaymentMethod::fromInput($input->paymentMethod));
            $violations->throwIfAny();

            /** @var DateTimeImmutable $dueDate */
            /** @var PaymentMethod $method */
            $installment = $account->reschedule($input->version, $installmentId, $dueDate, $method);
            $this->accounts->save($account);

            $this->audit->record(new AuditEntry('receivables.installment_rescheduled', 'receivables.installment', $installment->id, $actor->userId, [
                'plan_id' => $account->id()->value,
                'installment_number' => $installment->number,
                'due_date_from' => $before->dueDate->format('Y-m-d'),
                'due_date_to' => $dueDate->format('Y-m-d'),
                'payment_method_from' => $before->method->value,
                'payment_method_to' => $method->value,
            ]));

            return $this->desk->view($account, $actor);
        });
    }
}
