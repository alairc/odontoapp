<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Operators;

use OdontoApp\Backoffice\Application\Port\BackofficeAudit;
use OdontoApp\Backoffice\Application\Port\BackofficeAuditEntry;
use OdontoApp\Backoffice\Application\Port\BackofficeTransaction;
use OdontoApp\Backoffice\Application\Port\OperatorPasswordHasher;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Creates an operator with a provisional password, shown once (RN-BKO-008,
 * RN-BKO-011). Only the server command calls it: there is no route for it
 * (CA-BKO-007).
 */
#[NoPermissionRequired(reason: 'Command line only, on the server (RN-BKO-008).')]
final readonly class CreateOperator
{
    public function __construct(
        private OperatorRepository $operators,
        private OperatorPasswordHasher $hasher,
        private BackofficeTransaction $transaction,
        private BackofficeAudit $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED (e-mail, name) or OPERATOR_EMAIL_IN_USE
     */
    public function handle(string $email, string $name): ProvisionalPassword
    {
        $violations = new Violations;
        $parsedEmail = $violations->collect('email', static fn (): Email => new Email($email));
        $parsedName = $violations->collect('name', static fn (): PersonName => new PersonName($name));
        $violations->throwIfAny();

        /** @var Email $parsedEmail */
        /** @var PersonName $parsedName */
        $provisional = ProvisionalPassword::generate();
        $now = $this->clock->now();
        $operator = Operator::create(Uuid::generate($this->clock), $parsedEmail, $parsedName, $this->hasher->hash($provisional->asPassword()->value), $now);

        $this->transaction->run(function () use ($operator, $now): void {
            $this->operators->add($operator);
            $this->audit->record(new BackofficeAuditEntry('backoffice.operator_created', 'command', $operator->id(), null, $now));
        });

        return $provisional;
    }
}
