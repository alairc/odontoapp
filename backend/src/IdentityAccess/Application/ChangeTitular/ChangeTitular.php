<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\ChangeTitular;

use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeMailer;
use OdontoApp\IdentityAccess\Application\Port\TitularChangeNotice;
use OdontoApp\IdentityAccess\Application\Port\TitularRoster;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Domain\TitularChange;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The backoffice makes another user of the account its titular (RN-BKO-025,
 * RN-IAM-014), with a reason and a fresh second factor (RN-BKO-016).
 *
 * The old titular stays a user, same kind, holding every key of the catalog
 * as explicit grants, so nothing changes for them that day (T-102); from now
 * on the new titular may restrict them. Both get an e-mail after the commit.
 */
#[RequiresOperator(stepUp: true)]
final readonly class ChangeTitular
{
    public function __construct(
        private ClinicDirectory $clinics,
        private TitularRoster $roster,
        private PermissionCatalog $catalog,
        private PermissionStore $permissions,
        private TitularChangeMailer $mailer,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private TransactionManager $transactions,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, STEP_UP_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG,
     *                         CLINIC_NOT_FOUND, USER_NOT_FOUND, TITULAR_NOT_FOUND, TITULAR_UNCHANGED or VERSION_CONFLICT
     */
    public function handle(Uuid $clinicId, Uuid $newTitular, string $reason): void
    {
        $operator = $this->operators->operatorId(stepUp: true);
        $reason = AuditReason::required($reason);

        $clinic = $this->clinics->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $notice = $this->tenant->run(
            new Tenant($clinic->clinicId, $clinic->timeZone),
            fn (): TitularChangeNotice => $this->transactions->transactional(function () use ($clinic, $newTitular, $reason, $operator): TitularChangeNotice {
                $members = $this->roster->members();
                $previous = self::find($members, static fn (AccountMember $member): bool => $member->isTitular);
                $next = self::find($members, static fn (AccountMember $member): bool => $member->userId->equals($newTitular));

                TitularChange::assertAllowed($previous?->userId, $newTitular, $next !== null);

                /** @var AccountMember $previous */
                /** @var AccountMember $next */
                $now = $this->clock->now();
                $this->roster->transfer($previous->userId, $next->userId, $now);

                $missing = array_values(array_diff($this->catalog->keys(), $this->permissions->grantedTo($previous->userId)));
                if ($missing !== []) {
                    $this->permissions->grant($previous->userId, $missing, null, $now);
                }

                $this->audit->record(new AuditEntry('identity.titular_changed', 'identity.user', $next->userId, $operator, [
                    'previous_titular' => $previous->userId->value,
                    'reason' => $reason,
                ]));

                return new TitularChangeNotice($clinic->tradeName, $previous, $next);
            }),
        );

        $this->mailer->send($notice);
    }

    /**
     * @param  list<AccountMember>  $members
     * @param  callable(AccountMember): bool  $match
     */
    private static function find(array $members, callable $match): ?AccountMember
    {
        foreach ($members as $member) {
            if ($match($member)) {
                return $member;
            }
        }

        return null;
    }
}
