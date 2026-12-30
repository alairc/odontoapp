<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Plan;

/** How often a plan is charged (RN-ASS-002). */
enum BillingPeriod: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
}
