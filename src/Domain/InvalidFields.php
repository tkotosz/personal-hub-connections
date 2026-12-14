<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Values that do not fit the provider's fields: one missing, an unknown one, or an expiry asked for and not given. */
final readonly class InvalidFields implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
