<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A provider definition connections cannot use, and why. */
final readonly class InvalidDefinition implements DomainError
{
    #[NoThrow]
    public function __construct(public string $provider, public string $reason)
    {
    }
}
