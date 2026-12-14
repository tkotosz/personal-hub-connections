<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/**
 * A connection: a named credential of the owner's at a provider, with its own client (the app at
 * an oauth2 provider, its id here), the scopes asked for and granted, the services it is granted
 * to, and where it stands. Its secrets (the client secret, tokens, secret field values) are not
 * in it: the store hands them out only to the use cases that need them.
 */
final readonly class Credential
{
    /**
     * @param list<string> $scopes asked for when connecting (oauth2)
     * @param list<string> $grantedScopes what the provider granted (oauth2), [] until connected
     * @param array<string, string> $plainFields the values of the fields not marked secret
     * @param list<string> $secretFieldsSet the secret fields that have a value
     * @param list<string> $grants the services it is granted to, by name
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public string $provider,
        public string $name,
        public Kind $kind,
        public array $scopes,
        public array $grantedScopes,
        public ?string $account,
        public CredentialStatus $status,
        public ?DateTimeImmutable $expiresAt,
        public array $plainFields,
        public array $secretFieldsSet,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $connectedAt = null,
        public ?DateTimeImmutable $lastUsedAt = null,
        public ?string $lastError = null,
        public array $grants = [],
        public ?string $clientId = null,
    ) {
    }

    /**
     * The scopes the connection has: the granted ones once connected, before that the ones it
     * asks for (a grant may be given before the connect).
     *
     * @return list<string>
     */
    #[NoThrow]
    public function effectiveScopes(): array
    {
        return $this->status === CredentialStatus::NotConnected ? $this->scopes : $this->grantedScopes;
    }

    /**
     * The scopes of `$needed` it lacks.
     *
     * @param list<string> $needed
     * @return list<string>
     */
    #[NoThrow]
    public function lacks(array $needed): array
    {
        return array_values(array_diff($needed, $this->effectiveScopes()));
    }
}
