<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The connection's provider refused it: the owner reconnects it. */
final readonly class Failing implements DomainError
{
    #[NoThrow]
    public function __construct(public string $id)
    {
    }
}
