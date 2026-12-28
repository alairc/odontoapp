<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

/** What a column of a report holds, so that each file writes it its own way (RN-REL-012). */
enum ColumnKind
{
    case Text;
    /** "Y-m-d" */
    case Date;
    /** Cents. */
    case Money;
    case Number;
}
