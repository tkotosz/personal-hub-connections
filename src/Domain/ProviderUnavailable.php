<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The provider did not answer, or answered with a server error: try again later. */
final readonly class ProviderUnavailable implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
