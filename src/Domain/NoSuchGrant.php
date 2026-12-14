<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The connection is not granted to the service. */
final readonly class NoSuchGrant implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id, public string $service)
    {
    }
}
