<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A service needs a provider, with at least these scopes (its `connections.yaml`, `uses`). */
final readonly class Need
{
    /** @param list<string> $scopes */
    #[NoThrow]
    public function __construct(public string $service, public string $provider, public array $scopes)
    {
    }
}
