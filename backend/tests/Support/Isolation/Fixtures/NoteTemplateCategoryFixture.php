<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\ClinicalRecords\TemplateInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** note-templates/{category}: a category of the clinic, at version 1; the body serves both PUT and DELETE. */
final class NoteTemplateCategoryFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $id = TemplateInput::stored($clinicId, 'Cirurgia '.bin2hex(random_bytes(3)));

        return new CrossTenantCall(['category' => $id->value], ['version' => 1, 'name' => 'Cirurgia', 'phrases' => ['Sutura com fio de seda 4-0.']]);
    }
}
