<?php

declare(strict_types=1);

/*
| Settings of ClinicalRecords (PRD-004). System settings, with no screen for
| the clinic in v1.
*/

return [

    // How long an anamnesis link stays valid, in hours (RN-PRO-016, D-077).
    'anamnesis_link_hours' => 72,

    // Bytes of exam files a clinic without a plan may keep, removed ones
    // included (RN-PRO-034, D-072, D-094): 5 GB. With a plan, its limit applies.
    'exam_storage_bytes' => 5 * 1024 * 1024 * 1024,

];
