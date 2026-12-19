<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\ListPatients;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Where the next page of patients starts (ADR-0002 §2: cursor pagination): the
 * registration instant and the id of the last patient shown. Opaque to the
 * client, which only sends back what it received.
 */
final readonly class PatientCursor
{
    private const string FORMAT = 'Y-m-d\TH:i:s.uP';

    public function __construct(
        public DateTimeImmutable $registeredAt,
        public Uuid $patientId,
    ) {}

    /**
     * @throws DomainException CURSOR_INVALID
     */
    public static function decode(string $encoded): self
    {
        $plain = base64_decode(strtr($encoded, '-_', '+/'), true);
        $parts = $plain === false ? [] : explode('|', $plain);
        $instant = count($parts) === 2 ? DateTimeImmutable::createFromFormat(self::FORMAT, $parts[0]) : false;

        if ($instant === false) {
            throw self::invalid();
        }

        try {
            return new self($instant, new Uuid($parts[1]));
        } catch (DomainException) {
            throw self::invalid();
        }
    }

    public function encode(): string
    {
        $plain = $this->registeredAt->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT).'|'.$this->patientId->value;

        return rtrim(strtr(base64_encode($plain), '+/', '-_'), '=');
    }

    private static function invalid(): DomainException
    {
        return DomainException::businessRule('CURSOR_INVALID', 'A página pedida não existe. Recarregue a lista.');
    }
}
