<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The OperatorGate of the modules (T-099): the operator of the backoffice
 * session, read again from the database, so a deactivated one is refused at
 * once (RN-BKO-008). With stepUp, the second factor must be recent (RN-BKO-016).
 */
final readonly class BackofficeOperatorGate implements OperatorGate
{
    public function __construct(
        private LoggedInOperator $loggedIn,
        private Clock $clock,
    ) {}

    public function operatorId(bool $stepUp = false): Uuid
    {
        $operator = $this->loggedIn->find()
            ?? throw DomainException::notAllowed('OPERATOR_REQUIRED', 'Esta ação é feita só no backoffice, por um operador conectado.');

        if ($stepUp) {
            $operator->assertRecentSecondFactor($this->clock->now());
        }

        return $operator->id();
    }
}
