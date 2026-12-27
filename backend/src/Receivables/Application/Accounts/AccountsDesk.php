<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Accounts;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Receivables\Contracts\Permissions;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the use cases of the accounts share: the account of a plan of an
 * active patient of the clinic, or 404 (ADR-0004, RN-PAC-030), and how it is
 * shown, with the names and whether the user may manage its payments
 * (RN-FIN-009).
 *
 * @phpstan-import-type AccountData from InstallmentsView
 */
final readonly class AccountsDesk
{
    public function __construct(
        private Authorizer $authorizer,
        private PlanAccountRepository $accounts,
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PLAN_INSTALLMENTS_NOT_FOUND
     */
    public function get(Uuid $planId): PlanAccount
    {
        $account = $this->accounts->find($planId);

        if ($account === null || ! $this->patients->isActivePatient($account->patientId())) {
            throw DomainException::notFound('PLAN_INSTALLMENTS_NOT_FOUND', 'Este plano não tem parcelas.');
        }

        return $account;
    }

    /**
     * @return AccountData
     */
    public function view(PlanAccount $account, Actor $actor): array
    {
        $names = $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), InstallmentsView::userIdsOf($account)));

        return InstallmentsView::of($account, $this->clock->today(), $names, $this->mayManagePayments($actor));
    }

    private function mayManagePayments(Actor $actor): bool
    {
        try {
            $this->authorizer->check($actor, new Permission(Permissions::PAYMENTS_MANAGE));
        } catch (DomainException $error) {
            if ($error->kind === ErrorKind::NotAllowed) {
                return false;
            }

            throw $error;
        }

        return true;
    }
}
