<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The data of an account that does not exist yet (RN-ASS-020, RN-ASS-026): a
 * sign-up of the site is checked by the same rules as the account it may
 * become. It writes nothing and needs no operator.
 */
interface AccountRegistration
{
    /**
     * The contractor and the profile as the account will keep them: documents and
     * phones without mask. Without a time zone, it is the one of the state of the
     * commercial address.
     *
     * @return array{ContractorData, ProfileData}
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function check(ContractorData $contractor, ProfileData $profile): array;

    /** @param  string  $document  CPF or CNPJ without mask, as check() returns it */
    public function documentInUse(string $document): bool;
}
