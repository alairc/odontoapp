<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Authorization;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Which financial numbers the actor may see (RN-REL-003): the ones asked for,
 * or, asking for the whole clinic without reports.financial, a Professional's
 * own ones. The narrowing goes in the question to the owner module, never on
 * its answer (ADR-0018 §6).
 */
final readonly class FinancialAccess
{
    public function __construct(private Authorizer $authorizer) {}

    /** Null: the actor sees none of the numbers asked for. */
    public function scopeFor(Actor $actor, ?Uuid $responsibleId): ?FinancialScope
    {
        $asked = new FinancialScope($responsibleId);

        if ($this->allows($actor, $asked)) {
            return $asked;
        }

        $own = new FinancialScope($actor->userId);

        return $responsibleId === null && $this->allows($actor, $own) ? $own : null;
    }

    /**
     * The same, for a report that has nothing else to show.
     *
     * @throws DomainException FORBIDDEN
     */
    public function requireScope(Actor $actor, ?Uuid $responsibleId): FinancialScope
    {
        $scope = $this->scopeFor($actor, $responsibleId);

        if ($scope === null) {
            $scope = new FinancialScope($responsibleId);
            $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL), $scope);
        }

        return $scope;
    }

    private function allows(Actor $actor, FinancialScope $scope): bool
    {
        try {
            $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL), $scope);
        } catch (DomainException $error) {
            if ($error->kind === ErrorKind::NotAllowed) {
                return false;
            }

            throw $error;
        }

        return true;
    }
}
