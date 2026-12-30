<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\IssueInvoices;

use DateTimeZone;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\BillingContact;
use OdontoApp\Subscriptions\Domain\ValueObject\BilledParty;

/**
 * What the billing needs from the account, by the Contracts of its owners: the
 * time zone, the fiscal data of now and who receives the e-mails. While no
 * titular accepted the invitation, the one invited does; without any, the
 * e-mail for the fiscal note.
 */
final readonly class BilledAccount
{
    private function __construct(
        public Tenant $tenant,
        public BilledParty $party,
        public BillingContact $contact,
    ) {}

    /**
     * @throws DomainException CLINIC_NOT_FOUND
     */
    public static function find(Uuid $clinicId, ClinicAccounts $accounts, AccountMembers $members): self
    {
        $account = $accounts->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');
        $contractor = $account->contractor;
        $profile = $account->profile;
        $titular = $members->titulars([$clinicId])[$clinicId->value] ?? null;

        return new self(
            new Tenant($clinicId, new DateTimeZone($profile->timeZone ?? Clock::DEFAULT_TIME_ZONE)),
            new BilledParty($contractor->type, $contractor->legalName, $contractor->document, $contractor->municipalRegistration, $profile->fiscalAddress, $profile->invoiceEmail),
            new BillingContact($profile->tradeName, $titular->name ?? $profile->tradeName, $titular->email ?? $profile->invoiceEmail),
        );
    }
}
