<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No connection with this id. */
final readonly class UnknownCredential implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
