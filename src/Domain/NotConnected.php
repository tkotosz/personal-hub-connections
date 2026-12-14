<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The connection is not connected (never, or disconnected). */
final readonly class NotConnected implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
