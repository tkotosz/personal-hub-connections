<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The provider refused: a code, a refresh token or a client it does not accept. */
final readonly class ProviderRefused implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
