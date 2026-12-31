<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\DecideSignup;

use OdontoApp\Shared\Application\Audit\AuditReason;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\SignupMailer;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;

/** Refuses a request with an internal reason; the titular gets the standard message (RN-ASS-032). */
#[RequiresOperator]
final readonly class RejectSignup
{
    public function __construct(
        private SignupRepository $signups,
        private SignupMailer $mailer,
        private TransactionManager $transactions,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, REASON_REQUIRED, REASON_TOO_LONG, SIGNUP_NOT_FOUND or SIGNUP_EXPIRED
     */
    public function handle(Uuid $signupId, string $reason): void
    {
        $operator = $this->operators->operatorId();
        $reason = AuditReason::required($reason);

        $this->transactions->transactional(function () use ($signupId, $reason, $operator): void {
            $signup = $this->signups->getPending($signupId);
            $signup->reject($reason, $operator, $this->clock->now());
            $this->signups->saveDecision($signup);
            $this->mailer->refused($signup);
        });
    }
}
