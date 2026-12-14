<?php

declare(strict_types=1);

namespace Tests\Support\Backoffice;

use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An operator of the backoffice for the tests of the modules, without the
 * session nor the second factor: the OperatorGate answers with a fixed id while
 * the work runs, then the real gate is back. Tests of the gate itself use the
 * real one (BackofficeFlow).
 */
final readonly class AsOperator implements OperatorGate
{
    public const string ID = '01936a00-0000-7000-8000-0000000000bb';

    private function __construct(
        private Uuid $operatorId,
        private bool $recentSecondFactor,
    ) {}

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function run(callable $work, string $operatorId = self::ID, bool $recentSecondFactor = true): mixed
    {
        $container = app();
        // The real gate is a plain binding: shared only when a test put an instance there (a nested run).
        $previous = $container->isShared(OperatorGate::class) ? $container->make(OperatorGate::class) : null;

        $container->instance(OperatorGate::class, new self(new Uuid($operatorId), $recentSecondFactor));

        try {
            return $work();
        } finally {
            $container->forgetInstance(OperatorGate::class);

            if ($previous !== null) {
                $container->instance(OperatorGate::class, $previous);
            }
        }
    }

    public function operatorId(bool $stepUp = false): Uuid
    {
        if ($stepUp && ! $this->recentSecondFactor) {
            throw DomainException::notAllowed('STEP_UP_REQUIRED', 'Digite de novo o código do autenticador para confirmar esta ação.');
        }

        return $this->operatorId;
    }
}
