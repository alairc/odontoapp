<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

/**
 * Tells both people that the titular changed: a change made by the support
 * must never go unnoticed by the person who lost the titularity (T-102).
 * Called inside the transaction of the change, in the account's tenant (RN-NOT-001).
 */
interface TitularChangeMailer
{
    public function send(TitularChangeNotice $notice): void;
}
