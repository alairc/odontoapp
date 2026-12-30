<?php

declare(strict_types=1);
use OdontoApp\Notifications\Infrastructure\Delivery\EmailDispatcher;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;

/*
| Classes allowed to use the "pgsql_system" connection (odonto_system, BYPASSRLS),
| ADR-0004 §4: processes that cross accounts on purpose. Every other class runs
| as odonto_app, under the TenantContext and RLS.
|
| Checked by tests/Architecture/SecurityRulesTest.php: the connection name may
| appear only in config/database.php and in the files of these classes.
| Plain array, no env() and no helpers: read without Laravel.
*/

return [

    // Reads the outbox of every clinic and sends it to the queue (ADR-0001 §5).
    OutboxRelay::class,

    // Sends and purges the e-mail notices of every clinic (ADR-0012 §8).
    EmailDispatcher::class,

];
