<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * For the use cases of sensitive actions (RN-BKO-016): refuses when the last
 * second factor of the operator is older than 15 minutes. The screen asks the
 * code first; the use case checks again, so a direct call cannot skip it
 * (ADR-0016 §4).
 */
final readonly class StepUp
{
    public function __construct(
        private LoggedInOperator $loggedIn,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_SESSION_ENDED or STEP_UP_REQUIRED
     */
    public function assertRecent(): void
    {
        $this->loggedIn->get()->assertRecentSecondFactor($this->clock->now());
    }

    /** Whether a sensitive action can run now without asking the code. */
    public function isRecent(): bool
    {
        try {
            $this->assertRecent();

            return true;
        } catch (DomainException) {
            return false;
        }
    }
}
