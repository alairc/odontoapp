<?php

declare(strict_types=1);

/*
| Backoffice (ADR-0016). Infrastructure settings only, changed by deploy and
| never by a screen (RN-BKO-003). The rules themselves (lock, step-up, session
| limits) are in the Backoffice domain.
*/

$list = static fn (string $value): array => array_values(array_filter(
    array_map(trim(...), explode(',', $value)),
    static fn (string $item): bool => $item !== '',
));

return [

    // Host of the panel (ADR-0016 §1): backoffice.<domain>, never a path of the app.
    'domain' => env('BACKOFFICE_DOMAIN', 'backoffice.localhost'),

    // IPs and CIDR ranges allowed in (RN-BKO-002). Empty: nobody (RN-BKO-003).
    'allowed_ips' => $list((string) env('BACKOFFICE_ALLOWED_IPS')),

    // Key of the TOTP secrets, apart from APP_KEY (RN-BKO-015): "base64:" + 32 bytes.
    'totp_key' => env('BACKOFFICE_TOTP_KEY'),

    // Session cookie of the panel (RN-BKO-001). Secure gives the "__Host-" prefix;
    // only a local environment without HTTPS turns it off.
    'session_cookie' => 'odonto_backoffice',
    'secure_cookie' => (bool) env('BACKOFFICE_SECURE_COOKIE', true),

];
