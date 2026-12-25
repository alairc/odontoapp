<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Patients\Domain\Gender;
use OdontoApp\Patients\Domain\MaritalStatus;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Phone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Everything typed in the patient's record (PRD-002 §2.1). Only the name is
 * required (RN-PAC-001, RN-PAC-002); every other field is optional and validated
 * when given, and all broken fields are reported at once (RN-GER-008).
 *
 * The legal guardian is kept only for a minor (RN-PAC-011): for an adult, or
 * without a birth date, it is dropped (T-138). The insurance card is kept only
 * with an insurance price table (RN-PAC-008): a Particular patient has none.
 *
 * @phpstan-import-type AddressInput from PatientAddress
 * @phpstan-import-type GuardianInput from LegalGuardian
 *
 * @phpstan-type PatientInput array{
 *     name: string,
 *     cpf?: ?string,
 *     birth_date?: ?string,
 *     gender?: ?string,
 *     marital_status?: ?string,
 *     rg?: ?string,
 *     profession?: ?string,
 *     email?: ?string,
 *     mobile?: ?string,
 *     phone?: ?string,
 *     referral?: ?string,
 *     address?: AddressInput,
 *     reference_dentist_id?: ?string,
 *     guardian?: GuardianInput,
 *     price_table_id?: ?string,
 *     insurance_card?: ?string,
 * }
 */
final readonly class PatientData
{
    /** RN-PAC-010. */
    public const int EMAIL_MAX_LENGTH = 150;

    /** RN-PAC-008. */
    public const int INSURANCE_CARD_MAX_LENGTH = 30;

    public function __construct(
        public PatientName $name,
        public ?Cpf $cpf,
        public ?BirthDate $birthDate,
        public ?Gender $gender,
        public ?MaritalStatus $maritalStatus,
        public ?FreeText $rg,
        public ?FreeText $profession,
        public ?Email $email,
        public ?Phone $mobile,
        public ?Phone $phone,
        public ?FreeText $referral,
        public PatientAddress $address,
        public ?Uuid $referenceDentistId,
        public ?LegalGuardian $guardian,
        public ?Uuid $priceTableId = null,
        public ?FreeText $insuranceCard = null,
    ) {}

    /**
     * @param  PatientInput  $input
     * @param  DateTimeImmutable  $today  the clinic's today (Clock::today)
     *
     * @throws DomainException VALIDATION_FAILED with a violation per broken field
     */
    public static function fromInput(array $input, DateTimeImmutable $today): self
    {
        $violations = new Violations;
        $given = static fn (?string $value): ?string => $value === null || trim($value) === '' ? null : $value;

        $name = $violations->collect('name', static fn (): PatientName => new PatientName($input['name']));
        $cpf = $violations->collect('cpf', static fn (): ?Cpf => ($value = $given($input['cpf'] ?? null)) === null ? null : new Cpf($value));
        $birthDate = $violations->collect('birth_date', static fn (): ?BirthDate => ($value = $given($input['birth_date'] ?? null)) === null ? null : new BirthDate($value, $today));
        $gender = $violations->collect('gender', static fn (): ?Gender => self::option(Gender::class, $given($input['gender'] ?? null), 'GENDER_INVALID', 'Gênero inválido.'));
        $maritalStatus = $violations->collect('marital_status', static fn (): ?MaritalStatus => self::option(MaritalStatus::class, $given($input['marital_status'] ?? null), 'MARITAL_STATUS_INVALID', 'Estado civil inválido.'));
        $rg = $violations->collect('rg', static fn (): ?FreeText => FreeText::optional($input['rg'] ?? null, 20));
        $profession = $violations->collect('profession', static fn (): ?FreeText => FreeText::optional($input['profession'] ?? null, 80));
        $email = $violations->collect('email', static fn (): ?Email => ($value = $given($input['email'] ?? null)) === null ? null : self::email($value));
        $mobile = $violations->collect('mobile', static fn (): ?Phone => ($value = $given($input['mobile'] ?? null)) === null ? null : self::mobile($value));
        $phone = $violations->collect('phone', static fn (): ?Phone => ($value = $given($input['phone'] ?? null)) === null ? null : new Phone($value));
        $referral = $violations->collect('referral', static fn (): ?FreeText => FreeText::optional($input['referral'] ?? null, 200));
        $address = $violations->collect('address', static fn (): PatientAddress => PatientAddress::fromInput($input['address'] ?? []));
        $dentist = $violations->collect('reference_dentist_id', static fn (): ?Uuid => ($value = $given($input['reference_dentist_id'] ?? null)) === null ? null : self::dentist($value));
        $guardian = $violations->collect('guardian', static fn (): LegalGuardian => LegalGuardian::fromInput($input['guardian'] ?? []));
        $table = $violations->collect('price_table_id', static fn (): ?Uuid => ($value = $given($input['price_table_id'] ?? null)) === null ? null : self::priceTable($value));
        $card = $violations->collect('insurance_card', static fn (): ?FreeText => FreeText::optional($input['insurance_card'] ?? null, self::INSURANCE_CARD_MAX_LENGTH));

        $violations->throwIfAny();

        /** @var PatientName $name */
        /** @var PatientAddress $address */
        /** @var LegalGuardian $guardian */
        $minor = $birthDate instanceof BirthDate && $birthDate->isMinorOn($today);

        return new self(
            $name,
            $cpf,
            $birthDate,
            $gender,
            $maritalStatus,
            $rg,
            $profession,
            $email,
            $mobile,
            $phone,
            $referral,
            $address,
            $dentist,
            $minor && ! $guardian->isEmpty() ? $guardian : null,
            $table,
            $table === null ? null : $card,
        );
    }

    /**
     * The same data, Particular (RN-PAC-008): without an insurance table nor card.
     */
    public function particular(): self
    {
        return new self(
            $this->name,
            $this->cpf,
            $this->birthDate,
            $this->gender,
            $this->maritalStatus,
            $this->rg,
            $this->profession,
            $this->email,
            $this->mobile,
            $this->phone,
            $this->referral,
            $this->address,
            $this->referenceDentistId,
            $this->guardian,
        );
    }

    /** RN-PAC-006. */
    public function ageOn(DateTimeImmutable $today): ?int
    {
        return $this->birthDate?->ageOn($today);
    }

    /** A minor without the guardian's name: the record shows "Responsável legal não informado" (RN-PAC-011). */
    public function guardianMissingOn(DateTimeImmutable $today): bool
    {
        return $this->birthDate instanceof BirthDate && $this->birthDate->isMinorOn($today) && $this->guardian?->name === null;
    }

    /**
     * @template E of Gender|MaritalStatus
     *
     * @param  class-string<E>  $enum
     * @return E|null
     */
    private static function option(string $enum, ?string $value, string $code, string $message): Gender|MaritalStatus|null
    {
        if ($value === null) {
            return null;
        }

        return $enum::tryFrom($value) ?? throw DomainException::businessRule($code, $message);
    }

    private static function email(string $value): Email
    {
        $email = new Email($value);

        if (mb_strlen($email->value) > self::EMAIL_MAX_LENGTH) {
            throw DomainException::businessRule('EMAIL_TOO_LONG', 'O e-mail pode ter no máximo 150 caracteres.');
        }

        return $email;
    }

    /** RN-PAC-004: the mobile is a mobile (11 digits). */
    private static function mobile(string $value): Phone
    {
        $phone = new Phone($value);

        if (! $phone->isMobile()) {
            throw DomainException::businessRule('MOBILE_INVALID', 'Informe um celular com DDD e 9 dígitos.');
        }

        return $phone;
    }

    private static function priceTable(string $value): Uuid
    {
        try {
            return new Uuid($value);
        } catch (DomainException) {
            throw DomainException::businessRule('PRICE_TABLE_INVALID', 'Escolha uma tabela de convênio da clínica.');
        }
    }

    private static function dentist(string $value): Uuid
    {
        try {
            return new Uuid($value);
        } catch (DomainException) {
            throw DomainException::businessRule('REFERENCE_DENTIST_INVALID', 'Escolha um profissional da clínica.');
        }
    }
}
