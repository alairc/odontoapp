<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Signups;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;

/** One sign-up in analysis (RN-ASS-030). */
#[RequiresOperator]
final readonly class GetSignup
{
    public function __construct(
        private Signups $signups,
        private OperatorGate $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED or SIGNUP_NOT_FOUND
     */
    public function handle(Uuid $signupId): SignupRecord
    {
        $this->operators->operatorId();

        return $this->signups->findPending($signupId)
            ?? throw DomainException::notFound('SIGNUP_NOT_FOUND', 'Cadastro não encontrado ou já decidido.');
    }
}
