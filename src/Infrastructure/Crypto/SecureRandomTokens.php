<?php

declare(strict_types=1);

namespace App\Infrastructure\Crypto;

use App\Domain\RandomTokens;

/** 32 random bytes as base64url without padding (43 characters): a state, a PKCE verifier. */
final readonly class SecureRandomTokens implements RandomTokens
{
    public function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
