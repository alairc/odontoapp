<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Signup;

/** Where a sign-up of the site stands (RN-ASS-021, RN-ASS-031 to RN-ASS-033). Stored as text + CHECK. */
enum SignupStatus: string
{
    /** The e-mail of the titular is not confirmed: nobody analyses it, and it holds no document. */
    case Unconfirmed = 'unconfirmed';

    /** Waiting for an operator. */
    case Pending = 'pending';

    case Approved = 'approved';

    case Rejected = 'rejected';

    /** Nobody decided in 30 days. */
    case Expired = 'expired';
}
