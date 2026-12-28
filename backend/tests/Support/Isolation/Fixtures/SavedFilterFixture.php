<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Reporting\Domain\SavedFilters\FilterName;
use OdontoApp\Reporting\Domain\SavedFilters\ReportCriteria;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilter;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Tenancy\InTenant;

/** saved-filters/{filter}: a filter of the titular; the body serves both PUT and DELETE (RN-REL-026). */
final class SavedFilterFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $filter = SavedFilter::create(
            Uuid::generate(app(Clock::class)),
            $clinicId,
            $titular,
            new FilterName('Retorno '.bin2hex(random_bytes(3))),
            new ReportCriteria(ReportKey::PatientsToReturn, ['months' => 6]),
            PageOrientation::Portrait,
        );
        InTenant::run($clinicId, static fn () => app(SavedFilterRepository::class)->save($filter));

        return new CrossTenantCall(['filter' => $filter->id()->value], ['name' => 'Retorno de 12 meses', 'months' => 12]);
    }
}
