<?php

declare(strict_types=1);

/*
| IdentityAccess settings that are technical, not business rules. The login
| thresholds (RN-IAM-017) live in LoginAttempts, the invitation validity
| (RN-IAM-010) in Invitation.
*/

return [

    // Proof-of-work captcha of the login (D-032): leading zero bits of
    // SHA-256 the browser must find (16 ≈ 65 thousand hashes) and how long a
    // challenge lives.
    'captcha' => [
        'difficulty' => (int) env('CAPTCHA_DIFFICULTY', 16),
        'ttl_seconds' => 120,
    ],

];
