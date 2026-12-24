<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\PersonName;

/**
 * Legal guardian of a minor patient (RN-PAC-011): name, CPF and relationship,
 * all optional; they never prevent saving the patient.
 *
 * @phpstan-type GuardianInput array{name?: ?string, cpf?: ?string, relationship?: ?string}
 */
final readonly class LegalGuardian
{
    public function __construct(
        public ?PersonName $name,
        public ?Cpf $cpf,
        public ?FreeText $relationship,
    ) {}

    /**
     * @param  GuardianInput  $input
     *
     * @throws DomainException VALIDATION_FAILED with a violation per broken field
     */
    public static function fromInput(array $input): self
    {
        $violations = new Violations;
        $name = self::given($input['name'] ?? null);
        $cpf = self::given($input['cpf'] ?? null);

        $parts = [
            $violations->collect('name', static fn (): ?PersonName => $name === null ? null : new PersonName($name)),
            $violations->collect('cpf', static fn (): ?Cpf => $cpf === null ? null : new Cpf($cpf)),
            $violations->collect('relationship', static fn (): ?FreeText => FreeText::optional($input['relationship'] ?? null, 50)),
        ];

        $violations->throwIfAny();

        /** @var array{?PersonName, ?Cpf, ?FreeText} $parts */
        return new self(...$parts);
    }

    private static function given(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }

    public function isEmpty(): bool
    {
        return $this->name === null && $this->cpf === null && $this->relationship === null;
    }
}
