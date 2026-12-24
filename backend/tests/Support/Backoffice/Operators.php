<?php

declare(strict_types=1);

namespace Tests\Support\Backoffice;

use DateTimeImmutable;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Backoffice\Domain\Totp;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Backoffice\Domain\ValueObject\RecoveryCode;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Operators of the backoffice built in memory, with fictitious data. */
final class Operators
{
    public const string ID = '01936b00-0000-7000-8000-0000000000b1';

    public const string EMAIL = 'helena.operacao@odontoapp.example';

    public const string NOW = '2026-12-13 10:00:00';

    /** The RFC 6238 test secret ("12345678901234567890"), fictitious by construction. */
    public static function secret(): TotpSecret
    {
        return TotpSecret::fromBytes('12345678901234567890');
    }

    public static function at(string $time = self::NOW): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    /** The code the authenticator shows at a time. */
    public static function codeAt(DateTimeImmutable $at, ?TotpSecret $secret = null): string
    {
        return Totp::codeAt($secret ?? self::secret(), Totp::step($at));
    }

    /** A new operator, with the provisional password still to change. */
    public static function fresh(): Operator
    {
        return Operator::create(new Uuid(self::ID), new Email(self::EMAIL), new PersonName('Helena Prado'), new OperatorPasswordHash('$argon2id$provisoria'), self::at());
    }

    /**
     * An operator with the password changed and the authenticator of secret()
     * active since NOW, with the recovery codes of recoveryCodes().
     */
    public static function enrolled(): Operator
    {
        $operator = self::fresh();
        $operator->replaceProvisionalPassword(new OperatorPasswordHash('$argon2id$definitiva'), self::at());
        $operator->beginEnrollment('cifrado', self::at());
        $operator->confirmEnrollment(self::secret(), self::codeAt(self::at()), self::recoveryCodes(), self::at());

        return $operator;
    }

    /**
     * Ten fixed recovery codes.
     *
     * @return list<RecoveryCode>
     */
    public static function recoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < RecoveryCode::COUNT; $i++) {
            $codes[] = RecoveryCode::fromRandomBytes(str_repeat(chr(65 + $i), 5).str_repeat(chr(97 + $i), 5));
        }

        return $codes;
    }
}
