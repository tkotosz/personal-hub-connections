<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A provider's token address, as its definition describes it. A refusal (4xx: a code, a
 * refresh token or a client it does not accept) and a provider that does not answer (5xx, no
 * connection) are told apart: the first needs the owner, the second only time.
 */
interface OAuthClient
{
    public function exchangeCode(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        string $code,
        string $redirectUri,
        ?string $codeVerifier,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable;

    public function refresh(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        string $refreshToken,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable;

    /** @param list<string> $scopes */
    public function clientCredentials(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        array $scopes,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable;
}
