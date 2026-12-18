<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\ValueObject;

use DateTimeZone;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Phone;
use Throwable;

/**
 * What the clinic shows and uses day to day (RN-IAM-002, RN-ASS-026, RN-ASS-029):
 * trade name, commercial phone, fiscal and commercial addresses, e-mail for the
 * invoice and time zone (default America/Sao_Paulo, RN-GER-003).
 *
 * The fiscal address goes on the invoice; the commercial one on the documents
 * given to patients and defines the holidays of the agenda. They are independent.
 *
 * @phpstan-type AddressInput array{cep: string, street: string, number: string, complement?: ?string, district: string, city: string, state: string}
 */
final readonly class ClinicProfile
{
    public const int TRADE_NAME_MAX_LENGTH = 120;

    public function __construct(
        public FreeText $tradeName,
        public Phone $commercialPhone,
        public Address $fiscalAddress,
        public Address $commercialAddress,
        public Email $invoiceEmail,
        public DateTimeZone $timeZone,
    ) {}

    /**
     * @param  AddressInput  $fiscalAddress
     * @param  AddressInput  $commercialAddress
     *
     * @throws DomainException VALIDATION_FAILED with a violation per broken field
     */
    public static function fromInput(
        string $tradeName,
        string $commercialPhone,
        array $fiscalAddress,
        array $commercialAddress,
        string $invoiceEmail,
        ?string $timeZone = null,
    ): self {
        $violations = new Violations;

        $parts = [
            $violations->collect('trade_name', static fn (): FreeText => new FreeText($tradeName, self::TRADE_NAME_MAX_LENGTH)),
            $violations->collect('commercial_phone', static fn (): Phone => new Phone($commercialPhone)),
            $violations->collect('fiscal_address', static fn (): Address => self::address($fiscalAddress)),
            $violations->collect('commercial_address', static fn (): Address => self::address($commercialAddress)),
            $violations->collect('invoice_email', static fn (): Email => new Email($invoiceEmail)),
            $violations->collect('time_zone', static fn (): DateTimeZone => self::timeZone($timeZone ?? Clock::DEFAULT_TIME_ZONE)),
        ];

        $violations->throwIfAny();

        /** @var array{FreeText, Phone, Address, Address, Email, DateTimeZone} $parts */
        return new self(...$parts);
    }

    /**
     * The same profile with what the titular edits in the application (RN-IAM-007):
     * trade name, commercial phone, commercial address and time zone. The fiscal
     * address and the e-mail of the invoice stay: they belong to the contract.
     *
     * @param  AddressInput  $commercialAddress
     *
     * @throws DomainException VALIDATION_FAILED with a violation per broken field
     */
    public function withShownData(string $tradeName, string $commercialPhone, array $commercialAddress, string $timeZone): self
    {
        $violations = new Violations;

        $parts = [
            $violations->collect('trade_name', static fn (): FreeText => new FreeText($tradeName, self::TRADE_NAME_MAX_LENGTH)),
            $violations->collect('commercial_phone', static fn (): Phone => new Phone($commercialPhone)),
            $violations->collect('commercial_address', static fn (): Address => self::address($commercialAddress)),
            $violations->collect('time_zone', static fn (): DateTimeZone => self::timeZone($timeZone)),
        ];

        $violations->throwIfAny();

        /** @var array{FreeText, Phone, Address, DateTimeZone} $parts */
        [$name, $phone, $address, $zone] = $parts;

        return new self($name, $phone, $this->fiscalAddress, $address, $this->invoiceEmail, $zone);
    }

    /**
     * @param  AddressInput  $input
     */
    private static function address(array $input): Address
    {
        return Address::fromInput($input['cep'], $input['street'], $input['number'], $input['complement'] ?? null, $input['district'], $input['city'], $input['state']);
    }

    private static function timeZone(string $name): DateTimeZone
    {
        try {
            return new DateTimeZone($name);
        } catch (Throwable) {
            throw DomainException::businessRule('TIME_ZONE_INVALID', 'Fuso horário inválido.');
        }
    }
}
