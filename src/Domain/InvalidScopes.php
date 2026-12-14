<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Scopes that are no scopes: each 1 to 200 characters without spaces, at most 50. */
final readonly class InvalidScopes implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
