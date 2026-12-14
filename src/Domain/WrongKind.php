<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The action is not for this kind of provider (a client for a fields provider, fields for an oauth2 one). */
final readonly class WrongKind implements DomainError
{
    #[NoThrow]
    public function __construct(public string $provider, public string $expected)
    {
    }
}
