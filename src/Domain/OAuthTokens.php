<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * A connection's OAuth 2.0 tokens: the access token, its expiry (null: none given), the refresh token (null: none
 * given).
 */
final readonly class OAuthTokens
{
    #[NoThrow]
    public function __construct(
        public string $accessToken,
        public ?DateTimeImmutable $expiresAt,
        public ?string $refreshToken,
    ) {
    }

    /** Whether the access token is gone, or goes before `$before`. */
    #[NoThrow]
    public function expiresBefore(DateTimeImmutable $before): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= $before;
    }
}
