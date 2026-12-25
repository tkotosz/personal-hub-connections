<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** Whether a provider's login uses PKCE, and how the challenge is made of the verifier (RFC 7636). */
enum Pkce
{
    case None;
    case S256;
    /** the verifier itself: only for a provider that supports nothing better (MyAnimeList) */
    case Plain;

    /** As a provider definition says it: `false`, `true` (S256) or `plain`; null for anything else. */
    #[NoThrow]
    public static function from(mixed $value): ?self
    {
        return match ($value) {
            false => self::None,
            true => self::S256,
            'plain' => self::Plain,
            default => null,
        };
    }

    #[NoThrow]
    public function value(): bool|string
    {
        return match ($this) {
            self::None => false,
            self::S256 => true,
            self::Plain => 'plain',
        };
    }

    /** @return array<string, string> what the login page's address says of the verifier */
    public function challenge(string $verifier): array
    {
        return match ($this) {
            self::None => [],
            self::S256 => [
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
                'code_challenge_method' => 'S256',
            ],
            self::Plain => ['code_challenge' => $verifier, 'code_challenge_method' => 'plain'],
        };
    }
}
