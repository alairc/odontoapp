<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The operator of the login in progress, read again from the database at each
 * step: the session keeps only who typed the right password, and when. The
 * step comes from the operator, never from the session (RN-BKO-011).
 */
final readonly class PendingLogin
{
    public function __construct(
        private OperatorSession $session,
        private OperatorRepository $operators,
        private Clock $clock,
    ) {}

    /** The next step of the login in progress, or null when there is none. */
    public function step(): ?OnboardingStep
    {
        $operator = $this->operator();

        return $operator?->nextStep();
    }

    /**
     * @throws DomainException LOGIN_EXPIRED, or LOGIN_STEP_INVALID when the operator is at another step
     */
    public function at(OnboardingStep $expected): Operator
    {
        $operator = $this->operator() ?? throw DomainException::notAllowed('LOGIN_EXPIRED', 'Sua entrada expirou. Digite o e-mail e a senha de novo.');

        if ($operator->nextStep() !== $expected) {
            throw DomainException::conflict('LOGIN_STEP_INVALID', 'Esta etapa da entrada não vale agora. Siga a etapa indicada.');
        }

        return $operator;
    }

    private function operator(): ?Operator
    {
        $now = $this->clock->now();
        $operatorId = $this->session->pendingOperator($now);

        if ($operatorId === null) {
            return null;
        }

        $operator = $this->operators->get($operatorId);

        if (! $operator->isActive() || $operator->isLocked($now)) {
            $this->session->end();

            return null;
        }

        return $operator;
    }
}
