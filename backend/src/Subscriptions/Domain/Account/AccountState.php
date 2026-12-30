<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Account;

/** The situation of an account that exists (PRD-009 §8). Grace is still active: it only shows a warning. */
enum AccountState: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Delinquent = 'delinquent';
    case Suspended = 'suspended';
}
