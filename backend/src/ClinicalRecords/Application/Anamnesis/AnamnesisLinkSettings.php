<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Anamnesis;

use SensitiveParameter;

/**
 * How long an anamnesis link lasts (RN-PRO-016, 72 hours by system setting,
 * D-077) and where its page lives: the SPA at /anamnese/{token}.
 */
final readonly class AnamnesisLinkSettings
{
    public function __construct(
        public int $validityHours,
        private string $appUrl,
    ) {}

    public function url(#[SensitiveParameter] string $token): string
    {
        return rtrim($this->appUrl, '/').'/anamnese/'.$token;
    }

    /** The first name only, as the link and its e-mail show the patient (RN-PRO-016). */
    public static function firstName(string $name): string
    {
        return explode(' ', trim($name))[0];
    }
}
