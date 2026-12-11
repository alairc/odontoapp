<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\Error;

/**
 * Collects every broken rule before failing, so the user sees all of them at once
 * (RN-GER-008, ADR-0001 §7):
 *
 *     $violations = new Violations;
 *     $cpf = $violations->collect('cpf', fn () => new Cpf($input['cpf']));
 *     $email = $violations->collect('email', fn () => new Email($input['email']));
 *     $violations->throwIfAny();
 *
 * Only business-rule errors are collected; any other error goes up untouched.
 */
final class Violations
{
    public const string DEFAULT_CODE = 'VALIDATION_FAILED';

    public const string DEFAULT_MESSAGE = 'Há dados inválidos. Corrija os campos indicados.';

    /** @var list<Violation> */
    private array $items = [];

    public function add(Violation $violation): void
    {
        $this->items[] = $violation;
    }

    /**
     * Runs the factory; a business-rule error becomes violations under the field
     * and the result is null.
     *
     * @template T
     *
     * @param  callable(): T  $factory
     * @return T|null
     */
    public function collect(string $field, callable $factory): mixed
    {
        try {
            return $factory();
        } catch (DomainException $error) {
            if ($error->kind !== ErrorKind::BusinessRule) {
                throw $error;
            }

            if ($error->violations === []) {
                $this->add(new Violation($error->errorCode, $error->getMessage(), $field));
            }

            foreach ($error->violations as $violation) {
                $this->add($violation->under($field));
            }

            return null;
        }
    }

    /**
     * Like collect(), for a factory that already names its own fields (a value
     * object made of several inputs): its violations are kept as they are.
     *
     * @template T
     *
     * @param  callable(): T  $factory
     * @return T|null
     */
    public function collectAll(callable $factory): mixed
    {
        try {
            return $factory();
        } catch (DomainException $error) {
            if ($error->kind !== ErrorKind::BusinessRule) {
                throw $error;
            }

            if ($error->violations === []) {
                $this->add(new Violation($error->errorCode, $error->getMessage()));
            }

            foreach ($error->violations as $violation) {
                $this->add($violation);
            }

            return null;
        }
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @return list<Violation>
     */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * @throws DomainException business rule with every violation collected
     */
    public function throwIfAny(string $code = self::DEFAULT_CODE, string $message = self::DEFAULT_MESSAGE): void
    {
        if ($this->items !== []) {
            throw DomainException::businessRule($code, $message, ...$this->items);
        }
    }
}
