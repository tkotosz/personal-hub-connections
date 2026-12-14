<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A connect that is not waiting: the state is unknown, used already, or older than 10 minutes. */
final readonly class UnknownState implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason = "unknown")
    {
    }
}
