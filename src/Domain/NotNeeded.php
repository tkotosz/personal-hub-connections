<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The service's connections.yaml does not list the provider. */
final readonly class NotNeeded implements DomainError
{
    #[NoThrow]
    public function __construct(public string $service, public string $provider)
    {
    }
}
