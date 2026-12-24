<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Session;

use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/** The operator of the session, or null (RN-BKO-001). */
#[NoPermissionRequired(reason: 'Reads only the operator of the session itself.')]
final readonly class GetCurrentOperator
{
    public function __construct(private LoggedInOperator $loggedIn) {}

    public function handle(): ?OperatorView
    {
        $operator = $this->loggedIn->find();

        return $operator === null ? null : new OperatorView(
            $operator->id()->value,
            $operator->name()->value,
            $operator->email()->value,
            count($operator->recoveryCodeHashes()),
        );
    }
}
