<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Signups;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\Signups;

/** The sign-ups of the site in analysis, the oldest first, with their alerts (RN-ASS-030). */
#[RequiresOperator]
final readonly class ListSignups
{
    public function __construct(
        private Signups $signups,
        private OperatorGate $operators,
    ) {}

    /**
     * @return list<SignupRecord>
     *
     * @throws DomainException OPERATOR_REQUIRED
     */
    public function handle(): array
    {
        $this->operators->operatorId();

        return $this->signups->pending();
    }
}
