<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/**
 * GET and POST agendas/{professional}/blocks: the agenda of the titular, who
 * is a Professional. The body is a one-day block far ahead; GET ignores it.
 */
final class AgendaBlocksFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall(['professional' => $titular->value], ['from' => '2030-01-07', 'reason' => 'Congresso']);
    }
}
