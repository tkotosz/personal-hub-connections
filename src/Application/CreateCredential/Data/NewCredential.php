<?php

declare(strict_types=1);

namespace App\Application\CreateCredential\Data;

/**
 * The command: a connection to make, at a provider, with the owner's name for it, and for oauth2
 * its client (the app at the provider: id and secret) and the scopes to ask for.
 */
final readonly class NewCredential
{
    /** @param array<array-key, mixed> $scopes */
    public function __construct(
        public string $provider,
        public string $name,
        public array $scopes,
        public string $clientId = '',
        public string $clientSecret = '',
    ) {
    }
}
