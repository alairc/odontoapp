<?php

declare(strict_types=1);

/*
| Proxies whose X-Forwarded-For is believed (RN-BKO-004): an explicit list of
| IPs or CIDR ranges, never "*". Empty (the default): no proxy is trusted and
| the IP of the connection is the client's IP.
*/

return [

    'proxies' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES'))),
        static fn (string $proxy): bool => $proxy !== '' && $proxy !== '*' && $proxy !== '**',
    )),

];
