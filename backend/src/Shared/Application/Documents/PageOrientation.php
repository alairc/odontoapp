<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Documents;

/** Orientation of a rendered page (ADR-0008 §1): documents in portrait, some reports in landscape (D-051). */
enum PageOrientation: string
{
    case Portrait = 'portrait';
    case Landscape = 'landscape';
}
