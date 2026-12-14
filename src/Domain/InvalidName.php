<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A connection name that is empty or longer than 80 characters. */
final readonly class InvalidName implements DomainError
{
    #[NoThrow]
    public function __construct(public string $name)
    {
    }
}
