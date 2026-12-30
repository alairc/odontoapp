<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\AccountAccess;

use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Application\Port\SessionAuthenticator;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Whether a logged-in user may go on with a request (RN-IAM-005, ADR-0013 §5):
 *
 * - account suspended, or closed: the session ends here (CA-BKO-006);
 * - session older than the last suspension: it ends too;
 * - account delinquent: only what the delinquency screen needs (RN-ASS-062).
 */
#[NoPermissionRequired(reason: 'About the account, not the user: asked on every request, before any permission.')]
final readonly class CheckAccountAccess
{
    public function __construct(
        private AccountStatusReader $accounts,
        private SessionAuthenticator $session,
    ) {}

    /**
     * @param  bool  $openWhenDelinquent  the request is one of the delinquency screen
     * @return bool false when the session is over and the user has to log in again
     *
     * @throws DomainException ACCOUNT_NOT_ACTIVE or ACCOUNT_DELINQUENT
     */
    public function handle(bool $openWhenDelinquent): bool
    {
        $situation = $this->accounts->current();

        if (! $situation->status->allowsLogin()) {
            $this->session->end();

            throw $situation->status->refusal();
        }

        if ($situation->outlives($this->session->startedAt())) {
            $this->session->end();

            return false;
        }

        if ($situation->status === AccountStatus::Delinquent && ! $openWhenDelinquent) {
            throw DomainException::paymentRequired('ACCOUNT_DELINQUENT', 'O acesso desta conta está bloqueado por pendência financeira. Procure o titular da conta.');
        }

        return true;
    }
}
