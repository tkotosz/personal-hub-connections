<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * What connections keeps of a provider: the definition the owner confirmed (null until then),
 * the one used to reach it. Each connection has its own client (the app at the provider).
 */
final readonly class Provider
{
    #[NoThrow]
    public function __construct(public string $key, public ?ProviderDefinition $definition)
    {
    }
}
