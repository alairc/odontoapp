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
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Marks whether the invoice of an installment was issued, at any time, with
 * payments.manage (RN-FIN-012); it goes into the audit.
 *
 * @phpstan-import-type AccountData from InstallmentsView
 */
#[RequiresPermission(Permissions::PAYMENTS_MANAGE)]
final readonly class MarkInvoice
{
    public function __construct(
        private Authorizer $authorizer,
        private AccountsDesk $desk,
        private PlanAccountRepository $accounts,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @return AccountData
     *
     * @throws DomainException FORBIDDEN, PLAN_INSTALLMENTS_NOT_FOUND, INSTALLMENT_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $planId, Uuid $installmentId, bool $issued): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PAYMENTS_MANAGE));

        return $this->transactions->transactional(function () use ($actor, $planId, $installmentId, $issued): array {
            $account = $this->desk->get($planId);
            $before = $account->installment($installmentId)->invoiceIssued;
            $installment = $account->markInvoice($installmentId, $issued);

            if ($before !== $issued) {
                $this->accounts->save($account);
                $this->audit->record(new AuditEntry('receivables.invoice_marked', 'receivables.installment', $installment->id, $actor->userId, [
                    'plan_id' => $account->id()->value,
                    'installment_number' => $installment->number,
                    'invoice_issued' => $issued,
                ]));
            }

            return $this->desk->view($account, $actor);
        });
    }
}
