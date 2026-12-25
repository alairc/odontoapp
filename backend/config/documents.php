<?php

declare(strict_types=1);

/*
 * PDF of the clinical documents (ADR-0008): the Gotenberg that renders them.
 * Its own timeout (--api-timeout in compose.yaml) is 20 s; the client waits a
 * little longer, so the renderer answers first.
 */
return [
    'gotenberg' => [
        'url' => env('GOTENBERG_URL', 'http://gotenberg:3000'),
        'timeout_seconds' => 25,
    ],
];
