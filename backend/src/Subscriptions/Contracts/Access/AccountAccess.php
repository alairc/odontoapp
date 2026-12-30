<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Access;

/**
 * Whether the current clinic may use the application now (ADR-0013 §4). Asked at
 * the login and on every authenticated request, so a payment or a suspension
 * holds on the next one (RN-ASS-065, RN-BKO-023).
 */
interface AccountAccess
{
    public function current(): AccessSituation;
}
