<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

/** A mouth region a plan item may name instead of teeth (RN-PLA-013, D-023). */
enum Region: string
{
    case UpperArch = 'upper_arch';
    case LowerArch = 'lower_arch';
    case Sextant1 = 'sextant_1';
    case Sextant2 = 'sextant_2';
    case Sextant3 = 'sextant_3';
    case Sextant4 = 'sextant_4';
    case Sextant5 = 'sextant_5';
    case Sextant6 = 'sextant_6';
    case WholeMouth = 'whole_mouth';
}
