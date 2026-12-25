<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The percentage of a price adjustment (RN-CAT-018): from −50% to +100%, with
 * up to two decimals, kept in hundredths of a percent. Applied to a price, the
 * result is rounded to the cent, half a cent up (CA-CAT-005).
 */
final readonly class AdjustmentPercent
{
    public const int MIN_HUNDREDTHS = -5_000;

    public const int MAX_HUNDREDTHS = 10_000;

    /** @throws DomainException ADJUSTMENT_PERCENT_INVALID */
    private function __construct(public int $hundredths)
    {
        if ($hundredths < self::MIN_HUNDREDTHS || $hundredths > self::MAX_HUNDREDTHS) {
            throw self::invalid();
        }
    }

    /**
     * From what was typed: "10", "-12.5", "7,25" (comma or dot, up to two decimals).
     *
     * @throws DomainException ADJUSTMENT_PERCENT_INVALID
     */
    public static function fromInput(?string $value): self
    {
        $value = str_replace(',', '.', trim($value ?? ''));

        if (preg_match('/^([+-]?)(\d{1,3})(?:\.(\d{1,2}))?$/', $value, $parts) !== 1) {
            throw self::invalid();
        }

        $hundredths = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0');

        return new self($parts[1] === '-' ? -$hundredths : $hundredths);
    }

    /** The adjusted price: before × (1 + percent), half a cent up. */
    public function apply(Price $before): Price
    {
        return new Price(intdiv($before->cents() * (10_000 + $this->hundredths) + 5_000, 10_000));
    }

    /** As shown and audited: "10.00", "-12.50". */
    public function value(): string
    {
        return ($this->hundredths < 0 ? '-' : '').intdiv(abs($this->hundredths), 100).'.'.str_pad((string) (abs($this->hundredths) % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function invalid(): DomainException
    {
        return DomainException::businessRule('ADJUSTMENT_PERCENT_INVALID', 'Informe um percentual de −50% a +100%, com até duas casas decimais.');
    }
}
