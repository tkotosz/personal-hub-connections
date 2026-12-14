<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The provider's client (its id and secret) is not entered yet. */
final readonly class ClientMissing implements DomainError
{
    #[NoThrow]
    public function __construct(public string $provider)
    {
    }
}
