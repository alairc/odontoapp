<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The operator of the session, read again from the database: one deactivated or
 * with the second factor reset by command loses the session at the next
 * request (RN-BKO-008, RN-BKO-014).
 */
final readonly class LoggedInOperator
{
    public function __construct(
        private OperatorSession $session,
        private OperatorRepository $operators,
    ) {}

    /**
     * @throws DomainException OPERATOR_SESSION_ENDED
     */
    public function get(): Operator
    {
        return $this->find() ?? throw DomainException::notAllowed('OPERATOR_SESSION_ENDED', 'Sua sessão terminou. Entre de novo.');
    }

    public function find(): ?Operator
    {
        $operatorId = $this->session->operator();

        if ($operatorId === null) {
            return null;
        }

        $operator = $this->operators->get($operatorId);

        if (! $operator->isActive() || $operator->totpConfirmedAt() === null) {
            $this->session->end();

            return null;
        }

        return $operator;
    }
}
