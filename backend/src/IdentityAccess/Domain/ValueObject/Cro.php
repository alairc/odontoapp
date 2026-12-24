<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\StateCode;

/**
 * Registration of a dentist in the regional council: number and state
 * (RN-IAM-016). Optional for a professional, but required later to issue
 * prescriptions and certificates (RN-PRO).
 */
final readonly class Cro
{
    private const string NUMBER = '/^[0-9]{1,8}$/D';

    private function __construct(
        public string $number,
        public StateCode $state,
    ) {}

    /**
     * Null when neither field is filled. Reports every broken field, named
     * cro_number and cro_state.
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public static function fromInput(?string $number, ?string $state): ?self
    {
        $number = $number === null ? '' : (string) preg_replace('/[\s.\-\/]/', '', $number);
        $state = $state === null ? '' : trim($state);

        if ($number === '' && $state === '') {
            return null;
        }

        $violations = new Violations;

        if ($number === '') {
            $violations->add(self::incomplete('cro_number'));
        } elseif (preg_match(self::NUMBER, $number) !== 1) {
            $violations->add(new Violation('CRO_INVALID', 'Número do CRO inválido: use até 8 dígitos.', 'cro_number'));
        }

        $parsedState = null;
        if ($state === '') {
            $violations->add(self::incomplete('cro_state'));
        } else {
            $parsedState = $violations->collect('cro_state', static fn (): StateCode => new StateCode($state));
        }

        $violations->throwIfAny();

        /** @var StateCode $parsedState */
        return new self($number, $parsedState);
    }

    private static function incomplete(string $field): Violation
    {
        return new Violation('CRO_INCOMPLETE', 'Informe o número e a UF do CRO.', $field);
    }
}
