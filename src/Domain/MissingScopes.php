<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The connection lacks scopes the service needs. */
final readonly class MissingScopes implements DomainError
{
    /** @param list<string> $scopes the scopes it lacks */
    #[NoThrow]
    public function __construct(public string $service, public array $scopes)
    {
    }
}
