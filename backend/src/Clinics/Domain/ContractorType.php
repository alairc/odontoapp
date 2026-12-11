<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain;

/** Who signs the subscription (RN-ASS-025a, D-013). Stored as text + CHECK. */
enum ContractorType: string
{
    /** A clinic with CNPJ. */
    case Company = 'company';

    /** A self-employed professional with CPF. */
    case Individual = 'individual';
}
