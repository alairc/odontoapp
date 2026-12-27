<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Application\Logo;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A link to the image of the clinic's logo, valid for 5 minutes (ADR-0017 §3).
 * It signs the ID of the current logo: once replaced, an old link finds nothing.
 */
#[NoPermissionRequired(reason: 'Every member sees the logo of their own clinic, as the rest of its data (RN-IAM-007).')]
final readonly class IssueClinicLogoLink
{
    public function __construct(
        private ClinicLogoRepository $logos,
        private SignedLinks $links,
        private Clock $clock,
    ) {}

    /** The resource the link signs. */
    public static function resource(Uuid $logoId): string
    {
        return "clinics/logo/{$logoId->value}";
    }

    /**
     * @return array{url: string, expires_at: string}
     *
     * @throws DomainException CLINIC_LOGO_NOT_FOUND
     */
    public function handle(Actor $actor): array
    {
        $logo = $this->logos->find($actor->clinicId)
            ?? throw DomainException::notFound('CLINIC_LOGO_NOT_FOUND', 'A clínica não tem logotipo.');
        $link = $this->links->sign(self::resource($logo->id));

        return [
            'url' => "/api/v1/clinic/logo/{$logo->id->value}/content?{$link->query()}",
            'expires_at' => (new DateTimeImmutable("@{$link->expires}"))->setTimezone($this->clock->now()->getTimezone())->format(DateTimeInterface::ATOM),
        ];
    }
}
