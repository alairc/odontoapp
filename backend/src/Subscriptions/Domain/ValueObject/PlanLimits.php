<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;

/** The limits of a plan (RN-ASS-004): dentists, users and gigabytes of exams. Null is unlimited. */
final readonly class PlanLimits
{
    public const int MAX = 999_999;

    /**
     * @throws DomainException with every broken limit
     */
    public function __construct(
        public ?int $professionals,
        public ?int $users,
        public ?int $examStorageGb,
    ) {
        $violations = new Violations;

        foreach (['max_professionals' => $professionals, 'max_users' => $users, 'max_exam_storage_gb' => $examStorageGb] as $field => $limit) {
            $violations->collect($field, static function () use ($limit): void {
                if ($limit !== null && ($limit < 1 || $limit > self::MAX)) {
                    throw DomainException::businessRule('PLAN_LIMIT_INVALID', 'Informe um número inteiro de 1 a 999.999, ou deixe em branco para ilimitado.');
                }
            });
        }

        $violations->throwIfAny();
    }

    public function equals(self $other): bool
    {
        return $this->professionals === $other->professionals
            && $this->users === $other->users
            && $this->examStorageGb === $other->examStorageGb;
    }
}
