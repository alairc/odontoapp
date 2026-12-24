<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use DateTimeZone;
use Illuminate\Auth\GenericUser;
use OdontoApp\Shared\Application\Tenancy\ClinicMember;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Stand-in for the IdentityAccess user (phase 2): authenticated, belongs to one
 * clinic. Fictitious data only.
 */
final class TestMember extends GenericUser implements ClinicMember
{
    public function __construct(
        private readonly Tenant $memberOf,
        string $id = '01936a00-0000-7000-8000-0000000000aa',
    ) {
        parent::__construct(['id' => $id, 'name' => 'Usuária de Teste']);
    }

    public static function of(string $clinicId, string $timeZone = 'America/Sao_Paulo'): self
    {
        return new self(new Tenant(new Uuid($clinicId), new DateTimeZone($timeZone)));
    }

    public function tenant(): Tenant
    {
        return $this->memberOf;
    }
}
