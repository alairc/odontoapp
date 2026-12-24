<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Cep;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\StateCode;

/**
 * Address of the patient, every part optional (RN-PAC-002). CEP kept as 8 digits
 * (RN-PAC-005); limits of RN-PAC-010: street 200, number 10, district 50. City
 * is text and the state a valid UF, as in the clinic address (T-062).
 *
 * @phpstan-type AddressInput array{cep?: ?string, street?: ?string, number?: ?string, complement?: ?string, district?: ?string, city?: ?string, state?: ?string}
 */
final readonly class PatientAddress
{
    public function __construct(
        public ?Cep $cep,
        public ?FreeText $street,
        public ?FreeText $number,
        public ?FreeText $complement,
        public ?FreeText $district,
        public ?FreeText $city,
        public ?StateCode $state,
    ) {}

    /**
     * @param  AddressInput  $input
     *
     * @throws DomainException VALIDATION_FAILED with a violation per broken part
     */
    public static function fromInput(array $input): self
    {
        $violations = new Violations;
        $cep = self::given($input['cep'] ?? null);
        $state = self::given($input['state'] ?? null);

        $parts = [
            $violations->collect('cep', static fn (): ?Cep => $cep === null ? null : new Cep($cep)),
            $violations->collect('street', static fn (): ?FreeText => FreeText::optional($input['street'] ?? null, 200)),
            $violations->collect('number', static fn (): ?FreeText => FreeText::optional($input['number'] ?? null, 10)),
            $violations->collect('complement', static fn (): ?FreeText => FreeText::optional($input['complement'] ?? null, 100)),
            $violations->collect('district', static fn (): ?FreeText => FreeText::optional($input['district'] ?? null, 50)),
            $violations->collect('city', static fn (): ?FreeText => FreeText::optional($input['city'] ?? null, 100)),
            $violations->collect('state', static fn (): ?StateCode => $state === null ? null : new StateCode($state)),
        ];

        $violations->throwIfAny();

        /** @var array{?Cep, ?FreeText, ?FreeText, ?FreeText, ?FreeText, ?FreeText, ?StateCode} $parts */
        return new self(...$parts);
    }

    private static function given(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
