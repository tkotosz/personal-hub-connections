<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * What connections keeps of a provider: the definition the owner confirmed (null until then)
 * and its client's id (the secret is kept too, never handed out).
 */
final readonly class Provider
{
    #[NoThrow]
    public function __construct(
        public string $key,
        public ?ProviderDefinition $definition,
        public ?string $clientId,
        public ?DateTimeImmutable $clientSetAt,
    ) {
    }
}
