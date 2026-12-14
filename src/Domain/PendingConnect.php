<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * A connect waiting for the provider to send the browser back: found by the hash of its `state`
 * (the state itself is never kept), with the PKCE verifier when the provider uses one.
 */
final readonly class PendingConnect
{
    #[NoThrow]
    public function __construct(
        public string $stateHash,
        public string $credentialId,
        public ?string $codeVerifier,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
