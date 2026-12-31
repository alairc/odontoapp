<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A request in analysis, as the operator sees it (RN-ASS-030). */
final readonly class SignupRecord
{
    public const string DISPOSABLE_EMAIL = 'disposable_email';

    public const string DOCUMENT_IN_USE = 'document_in_use';

    public const string EMAIL_IN_USE = 'email_in_use';

    public const string TRIAL_USED = 'trial_used';

    public const string PLAN_INACTIVE = 'plan_inactive';

    /** RN-ASS-033: more full days than these waiting stands out. */
    public const int DAYS_ON_TIME = 20;

    /**
     * @param  string  $contractorType  company or individual
     * @param  array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}  $fiscalAddress
     * @param  array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}  $commercialAddress
     * @param  list<string>  $alerts  the constants of this class
     * @param  int  $daysPending  full days since the e-mail was confirmed
     * @param  DateTimeImmutable  $expiresAt  without a decision (RN-ASS-033)
     */
    public function __construct(
        public Uuid $signupId,
        public Uuid $planId,
        public string $planName,
        public string $contractorType,
        public string $legalName,
        public string $document,
        public ?string $municipalRegistration,
        public string $tradeName,
        public string $commercialPhone,
        public array $fiscalAddress,
        public array $commercialAddress,
        public string $invoiceEmail,
        public string $timeZone,
        public string $titularName,
        public string $titularEmail,
        public string $titularMobile,
        public string $termsVersion,
        public string $privacyVersion,
        public DateTimeImmutable $termsAcceptedAt,
        public DateTimeImmutable $confirmedAt,
        public DateTimeImmutable $expiresAt,
        public int $daysPending,
        public array $alerts,
    ) {}

    /** RN-ASS-033: more than 20 days waiting. */
    public function isLate(): bool
    {
        return $this->daysPending > self::DAYS_ON_TIME;
    }
}
