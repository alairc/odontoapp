<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\LoginAttemptLog;
use OdontoApp\Backoffice\Application\Port\LoginOutcome;
use OdontoApp\Backoffice\Application\Port\OperatorPasswordHasher;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use SensitiveParameter;

/**
 * First step of the login to the backoffice: e-mail and password (RN-BKO-005).
 *
 * 1. A locked operator is refused even with the right password (CA-BKO-005).
 * 2. A wrong e-mail, a wrong password and a deactivated operator get the same
 *    answer, in the same time; a wrong password counts for the lock (RN-BKO-006).
 * 3. A right password opens no screen: it starts the login, which still needs
 *    the next step (RN-BKO-009, RN-BKO-011).
 *
 * Every attempt is logged with the IP (RN-BKO-006).
 */
#[NoPermissionRequired(reason: 'Public within the IP allowlist: this is how an operator starts a login.')]
final readonly class StartOperatorLogin
{
    public function __construct(
        private OperatorRepository $operators,
        private OperatorPasswordHasher $hasher,
        private OperatorSession $session,
        private LoginAttemptLog $attempts,
        private BackofficeTransaction $transaction,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_LOCKED or INVALID_CREDENTIALS
     */
    public function handle(string $email, #[SensitiveParameter] string $password, string $ip): OnboardingStep
    {
        $now = $this->clock->now();
        $typed = mb_strtolower(trim($email));
        $operator = $this->find($typed);

        $this->session->end();

        if ($operator?->isLocked($now) === true) {
            $this->attempts->record($typed, $operator->id(), $ip, LoginOutcome::Locked, $now);
            $operator->assertNotLocked($now);
        }

        if (! $this->hasher->verify($password, $operator?->passwordHash()) || $operator === null) {
            $this->transaction->run(function () use ($operator, $typed, $ip, $now): void {
                $operator?->recordFailure($now);
                if ($operator !== null) {
                    $this->operators->save($operator);
                }
                $this->attempts->record($typed, $operator?->id(), $ip, LoginOutcome::PasswordInvalid, $now);
            });

            throw self::invalidCredentials();
        }

        if (! $operator->isActive()) {
            $this->attempts->record($typed, $operator->id(), $ip, LoginOutcome::Disabled, $now);

            throw self::invalidCredentials();
        }

        $this->attempts->record($typed, $operator->id(), $ip, LoginOutcome::PasswordAccepted, $now);
        $this->session->beginLogin($operator->id(), $now);

        return $operator->nextStep();
    }

    private function find(string $email): ?Operator
    {
        try {
            return $this->operators->findByEmail(new Email($email));
        } catch (DomainException) {
            return null;
        }
    }

    private static function invalidCredentials(): DomainException
    {
        return DomainException::businessRule('INVALID_CREDENTIALS', 'E-mail ou senha incorretos.');
    }
}
