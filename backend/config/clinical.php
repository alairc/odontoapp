<?php

declare(strict_types=1);

/*
| Settings of ClinicalRecords (PRD-004). System settings, with no screen for
| the clinic in v1.
*/

return [

    // How long an anamnesis link stays valid, in hours (RN-PRO-016, D-077).
    'anamnesis_link_hours' => 72,

    // Bytes of exam files each clinic may keep, removed ones included, until
    // the subscription plans set it (RN-PRO-034, RN-ASS-009, D-072): 5 GB.
    'exam_storage_bytes' => 5 * 1024 * 1024 * 1024,

];
