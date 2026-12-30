<?php

declare(strict_types=1);

/*
| The public site (plans and sign-up, PRD-009 §3), on its own host.
*/

return [

    // Where the link that confirms the e-mail of a sign-up opens (RN-ASS-021).
    'url' => env('SITE_URL', 'http://www.localhost:8080'),

    // The versions of the legal texts in force (RN-ASS-020). A sign-up accepts
    // these and no other; the texts, and their first real version, come from the
    // owner of the product before the site opens (P-8, S12).
    'terms_version' => 'rascunho-1',
    'privacy_version' => 'rascunho-1',

];
