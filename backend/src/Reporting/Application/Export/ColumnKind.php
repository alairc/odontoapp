<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

/** What a column of a report holds, so that each file writes it its own way (RN-REL-012). */
enum ColumnKind
{
    case Text;

    /** A text read as one piece, never broken in two lines: a CPF, a phone, the number of a plan. */
    case Code;
    /** "Y-m-d" */
    case Date;
    /** Cents. */
    case Money;
    case Number;
}
