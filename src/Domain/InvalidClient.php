<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A client id or secret that is empty or too long (1 to 500 characters each). */
final readonly class InvalidClient implements DomainError
{
    #[NoThrow]
    public function __construct(public string $field)
    {
    }
}
