<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\DecideSignup;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;

/** The request became this account (RN-ASS-031). The Backoffice registers it in the same transaction. */
#[RequiresOperator]
final readonly class ApproveSignup
{
    public function __construct(
        private SignupRepository $signups,
        private TransactionManager $transactions,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, SIGNUP_NOT_FOUND or SIGNUP_EXPIRED
     */
    public function handle(Uuid $signupId, Uuid $accountId): void
    {
        $operator = $this->operators->operatorId();

        $this->transactions->transactional(function () use ($signupId, $accountId, $operator): void {
            $signup = $this->signups->getPending($signupId);
            $signup->approve($accountId, $operator, $this->clock->now());
            $this->signups->saveDecision($signup);
        });
    }
}
