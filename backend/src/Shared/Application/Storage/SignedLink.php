<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Storage;

/** Expiry (Unix seconds) and signature of a temporary link (ADR-0017 §2). */
final readonly class SignedLink
{
    public function __construct(
        public int $expires,
        public string $signature,
    ) {}

    /** Query string to append to the resource's URL. */
    public function query(): string
    {
        return http_build_query(['expires' => $this->expires, 'signature' => $this->signature]);
    }
}
