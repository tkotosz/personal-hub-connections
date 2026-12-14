<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No connection of the provider is granted to the service. */
final readonly class NotGranted implements DomainError
{
    #[NoThrow]
    public function __construct(public string $service, public string $provider)
    {
    }
}
