<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Domain\Totp;

/**
 * What the screen shows to register the authenticator (RN-BKO-011): the
 * otpauth URI, for the QR code, and the secret for typing by hand.
 */
final readonly class AuthenticatorEnrollment
{
    public const string ISSUER = 'OdontoApp Backoffice';

    public function __construct(
        public string $secret,
        public string $accountName,
    ) {}

    public function uri(): string
    {
        $label = rawurlencode(self::ISSUER).':'.rawurlencode($this->accountName);

        return 'otpauth://totp/'.$label.'?'.http_build_query([
            'secret' => $this->secret,
            'issuer' => self::ISSUER,
            'algorithm' => 'SHA1',
            'digits' => Totp::DIGITS,
            'period' => Totp::STEP_SECONDS,
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
