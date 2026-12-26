<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

/** How a plan's discount is given (RN-PLA-012). */
enum DiscountKind: string
{
    case Amount = 'amount';
    case Percent = 'percent';
}
