<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface OperatorRepository
{
    /**
     * @throws DomainException OPERATOR_EMAIL_IN_USE
     */
    public function add(Operator $operator): void;

    /**
     * @throws DomainException VERSION_CONFLICT when changed meanwhile
     */
    public function save(Operator $operator): void;

    /**
     * @throws DomainException OPERATOR_NOT_FOUND
     */
    public function get(Uuid $operatorId): Operator;

    public function findByEmail(Email $email): ?Operator;
}
