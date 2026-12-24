<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Cep;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\StateCode;

/**
 * A full address (RN-ASS-026): CEP, street, number, optional complement,
 * district, city and state. Every broken field is reported at once.
 *
 * The city is text for now; a reference table of municipalities (schema shared)
 * comes with the holidays of the agenda (RN-AGE-040).
 */
final readonly class Address
{
    public function __construct(
        public Cep $cep,
        public FreeText $street,
        public FreeText $number,
        public ?FreeText $complement,
        public FreeText $district,
        public FreeText $city,
        public StateCode $state,
    ) {}

    /**
     * @throws DomainException VALIDATION_FAILED with a violation per broken field
     */
    public static function fromInput(string $cep, string $street, string $number, ?string $complement, string $district, string $city, string $state): self
    {
        $violations = new Violations;

        $parts = [
            $violations->collect('cep', static fn (): Cep => new Cep($cep)),
            $violations->collect('street', static fn (): FreeText => new FreeText($street, 150)),
            $violations->collect('number', static fn (): FreeText => new FreeText($number, 20)),
            $violations->collect('complement', static fn (): ?FreeText => FreeText::optional($complement, 100)),
            $violations->collect('district', static fn (): FreeText => new FreeText($district, 100)),
            $violations->collect('city', static fn (): FreeText => new FreeText($city, 100)),
            $violations->collect('state', static fn (): StateCode => new StateCode($state)),
        ];

        $violations->throwIfAny();

        /** @var array{Cep, FreeText, FreeText, ?FreeText, FreeText, FreeText, StateCode} $parts */
        return new self(...$parts);
    }
}
