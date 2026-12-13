<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Operators;

use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;

/** Finds the operator a command names by e-mail. */
final readonly class OperatorDirectory
{
    public function __construct(private OperatorRepository $operators) {}

    /**
     * @throws DomainException EMAIL_INVALID or OPERATOR_NOT_FOUND
     */
    public function byEmail(string $email): Operator
    {
        return $this->operators->findByEmail(new Email($email))
            ?? throw DomainException::notFound('OPERATOR_NOT_FOUND', 'Operador não encontrado.');
    }
}
