<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\OperatorPasswordHasher;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPassword;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Security\CommonPasswords;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use SensitiveParameter;

/**
 * The first thing a new or reset operator does: replace the provisional password
 * (RN-BKO-011) with a strong one (RN-BKO-005). The new one cannot be the
 * provisional, which someone else has seen on the terminal.
 */
#[NoPermissionRequired(reason: 'Step of the login in progress, after the right password (RN-BKO-011).')]
final readonly class ChangeProvisionalPassword
{
    public function __construct(
        private PendingLogin $pending,
        private OperatorRepository $operators,
        private OperatorPasswordHasher $hasher,
        private CommonPasswords $commonPasswords,
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @return OnboardingStep the step after this one
     *
     * @throws DomainException LOGIN_EXPIRED, LOGIN_STEP_INVALID or VALIDATION_FAILED
     */
    public function handle(#[SensitiveParameter] string $password, #[SensitiveParameter] string $confirmation, string $ip): OnboardingStep
    {
        $operator = $this->pending->at(OnboardingStep::ChangePassword);

        $violations = new Violations;
        $valid = $violations->collectAll(static fn (): OperatorPassword => OperatorPassword::fromInput($password, $confirmation));

        if ($this->commonPasswords->contains($password)) {
            $violations->add(new Violation('PASSWORD_TOO_COMMON', 'Esta senha aparece em listas de senhas vazadas. Escolha outra.', 'password'));
        }

        if ($valid !== null && $this->hasher->verify($password, $operator->passwordHash())) {
            $violations->add(new Violation('PASSWORD_UNCHANGED', 'A nova senha precisa ser diferente da provisória.', 'password'));
        }

        $violations->throwIfAny();

        $now = $this->clock->now();
        $operator->replaceProvisionalPassword($this->hasher->hash($password), $now);

        $this->transaction->run(function () use ($operator, $ip, $now): void {
            $this->operators->save($operator);
            $this->audit->record(new BackofficeAuditEntry('backoffice.operator_password_changed', 'operator', $operator->id(), $ip, $now));
        });

        return $operator->nextStep();
    }
}
