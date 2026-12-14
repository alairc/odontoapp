<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Authorization;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Who may run a use case marked #[RequiresOperator]: only the operator logged
 * in to the backoffice (ADR-0016). Implemented by the Backoffice module, so the
 * modules that own the data never depend on it.
 */
interface OperatorGate
{
    /**
     * The operator of the backoffice session, for the audit trail.
     *
     * @param  bool  $stepUp  the last second factor must be at most 15 minutes old (RN-BKO-016)
     *
     * @throws DomainException OPERATOR_REQUIRED (403) without an operator, STEP_UP_REQUIRED (403) with an old code
     */
    public function operatorId(bool $stepUp = false): Uuid;
}
