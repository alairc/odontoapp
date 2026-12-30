<?php

declare(strict_types=1);

/*
| Data of the platform itself, shown to the clinics.
*/

return [

    // Shown in the delinquency screen (RN-ASS-062). Null until the platform has one.
    'support_email' => env('SUPPORT_EMAIL') ?: null,

];
