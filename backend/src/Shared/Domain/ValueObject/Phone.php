<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Brazilian phone number, kept as digits: area code (DDD) + number (RN-PAC-004).
 *
 * - mobile: 11 digits, the number starts with 9 ("(11) 98765-4321");
 * - landline: 10 digits, the number starts with 2 to 5 ("(11) 3456-7890").
 *
 * The area code must exist in the Anatel plan. Accepts the usual mask and the
 * +55 country code, which is dropped.
 */
final readonly class Phone
{
    /** The 67 area codes of the Anatel plan. */
    private const string AREA_CODE = '(1[1-9]|2[12478]|3[1-578]|4[1-9]|5[1345]|6[1-9]|7[134579]|8[1-9]|9[1-9])';

    /** Area code + number, only digits (10 or 11). */
    public string $value;

    public function __construct(string $value)
    {
        $value = trim($value);

        if (preg_match('/^(\+55)?[0-9() .\-]+$/', $value) !== 1) {
            throw self::invalid();
        }

        $digits = str_replace(['(', ')', ' ', '.', '-'], '', substr($value, str_starts_with($value, '+') ? 3 : 0));

        if (preg_match('/^'.self::AREA_CODE.'(9\d{8}|[2-5]\d{7})$/', $digits) !== 1) {
            throw self::invalid();
        }

        $this->value = $digits;
    }

    public function areaCode(): string
    {
        return substr($this->value, 0, 2);
    }

    public function isMobile(): bool
    {
        return strlen($this->value) === 11;
    }

    /** "(11) 98765-4321" or "(11) 3456-7890". */
    public function formatted(): string
    {
        return sprintf('(%s) %s-%s', $this->areaCode(), substr($this->value, 2, -4), substr($this->value, -4));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function invalid(): DomainException
    {
        return DomainException::businessRule('PHONE_INVALID', 'Telefone inválido. Informe o DDD e o número.');
    }
}
