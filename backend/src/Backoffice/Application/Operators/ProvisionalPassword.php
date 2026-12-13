<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Operators;

use OdontoApp\Backoffice\Domain\ValueObject\OperatorPassword;
use SensitiveParameter;

/**
 * A provisional password for an operator created or reset by command
 * (RN-BKO-008, RN-BKO-011): 20 random characters, without the ones easy to
 * confuse when read aloud or copied by hand. Shown once, on the terminal.
 */
final readonly class ProvisionalPassword
{
    public const int LENGTH = 20;

    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private function __construct(public string $value) {}

    public static function generate(): self
    {
        $value = '';
        $last = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::LENGTH; $i++) {
            $value .= self::ALPHABET[random_int(0, $last)];
        }

        return new self($value);
    }

    /** It always meets the operator password rules (RN-BKO-005). */
    public function asPassword(): OperatorPassword
    {
        return OperatorPassword::fromInput($this->value, $this->value);
    }

    public static function fromString(#[SensitiveParameter] string $value): self
    {
        return new self($value);
    }
}
