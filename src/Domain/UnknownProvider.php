<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A provider no service's file defines, and connections has not stored. */
final readonly class UnknownProvider implements DomainError
{
    #[NoThrow]
    public function __construct(public string $provider)
    {
    }
}
