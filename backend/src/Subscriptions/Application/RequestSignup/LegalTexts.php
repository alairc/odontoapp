<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\RequestSignup;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Subscriptions\Domain\Signup\AcceptedTerms;

/** The versions of the Terms of Use and of the Privacy Policy in force (RN-ASS-020, config/site.php). */
final readonly class LegalTexts
{
    public function __construct(
        public string $termsVersion,
        public string $privacyVersion,
    ) {}

    /**
     * Only the versions in force can be accepted: with a page open since before a
     * change, the person reads the new text first.
     *
     * @throws DomainException VALIDATION_FAILED on terms_version and privacy_version
     */
    public function accept(string $terms, string $privacy, string $ip, DateTimeImmutable $now): AcceptedTerms
    {
        $violations = new Violations;

        foreach ([
            ['terms_version', $terms, $this->termsVersion, 'os Termos de Uso', 'Os Termos de Uso mudaram.'],
            ['privacy_version', $privacy, $this->privacyVersion, 'a Política de Privacidade', 'A Política de Privacidade mudou.'],
        ] as [$field, $accepted, $current, $name, $changed]) {
            if ($accepted === '') {
                $violations->add(new Violation('TERMS_NOT_ACCEPTED', "Aceite {$name} para continuar.", $field));
            } elseif ($accepted !== $current) {
                $violations->add(new Violation('TERMS_OUTDATED', "{$changed} Recarregue a página, leia e aceite de novo.", $field));
            }
        }

        $violations->throwIfAny();

        return new AcceptedTerms($terms, $privacy, $now, $ip);
    }
}
