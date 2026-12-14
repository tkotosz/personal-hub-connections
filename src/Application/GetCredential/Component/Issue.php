<?php

declare(strict_types=1);

namespace App\Application\GetCredential\Component;

use App\Application\Common\Definitions;
use App\Application\GetCredential\Data\CredentialAsked;
use App\Application\GetCredential\Data\IssuedCredential;
use App\Domain\ClientMissing;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\CredentialStatus;
use App\Domain\Failing;
use App\Domain\Grant;
use App\Domain\Kind;
use App\Domain\NotConfirmed;
use App\Domain\NotConnected;
use App\Domain\NotGranted;
use App\Domain\NotNeeded;
use App\Domain\OAuthClient;
use App\Domain\OAuthTokens;
use App\Domain\ProviderDefinition;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\TokenAnswer;
use Psr\Clock\ClockInterface;

/**
 * The credential of the connection granted to the service. An access token expiring within 5
 * minutes is refreshed first, one refresh at a time per connection (the store locks it); a
 * provider refusing the refresh marks the connection failing. The store can be down: that throws.
 */
final readonly class Issue
{
    public const int REFRESH_BEFORE_SECONDS = 300;

    public function __construct(
        private Credentials $credentials,
        private Definitions $definitions,
        private OAuthClient $oauth,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        CredentialAsked $asked,
    ): IssuedCredential|NotNeeded|NotGranted|NotConnected|Failing|ClientMissing|NotConfirmed|ProviderUnavailable {
        if ($this->definitions->need($asked->service, $asked->provider) === null) {
            return new NotNeeded($asked->service, $asked->provider);
        }
        $credential = $this->credentials->grantedTo($asked->service, $asked->provider);
        if ($credential === null) {
            return new NotGranted($asked->service, $asked->provider);
        }
        if ($credential->status === CredentialStatus::NotConnected) {
            return new NotConnected($credential->id);
        }
        if ($credential->status === CredentialStatus::Failing) {
            return new Failing($credential->id);
        }
        $definition = $this->definitions->confirmed($credential->provider);
        if ($definition instanceof NotConfirmed) {
            return $definition;
        }
        $now = $this->clock->now();
        $issued = $credential->kind === Kind::Fields
            ? $this->fields($credential, $definition)
            : $this->token($credential, $definition);
        if ($issued instanceof IssuedCredential) {
            $this->credentials->used($credential->id, $now);
        }

        return $issued;
    }

    private function fields(Credential $credential, ProviderDefinition $definition): IssuedCredential
    {
        $values = $this->credentials->secretFields($credential->id) + $credential->plainFields;
        $applied = $definition->apply?->render($values) ?? ['headers' => [], 'query' => []];

        return new IssuedCredential(
            Kind::Fields,
            null,
            $credential->expiresAt,
            [],
            $credential->account,
            $values,
            $applied['headers'],
            $applied['query'],
        );
    }

    private function token(
        Credential $credential,
        ProviderDefinition $definition,
    ): IssuedCredential|NotConnected|Failing|ClientMissing|ProviderUnavailable {
        $now = $this->clock->now();
        $before = $now->modify('+' . self::REFRESH_BEFORE_SECONDS . ' seconds');
        $tokens = $this->credentials->tokens($credential->id);
        if ($tokens === null) {
            return new NotConnected($credential->id);
        }
        if ($tokens->expiresBefore($before)) {
            $clientId = $this->credentials->provider($credential->provider)?->clientId;
            $secret = $this->credentials->clientSecret($credential->provider);
            if ($clientId === null || $secret === null) {
                return new ClientMissing($credential->provider);
            }
            $tokens = $this->credentials->refresh(
                $credential->id,
                $before,
                fn (OAuthTokens $old): OAuthTokens|ProviderRefused|ProviderUnavailable => $this->renewed(
                    $definition,
                    $clientId,
                    $secret,
                    $old,
                    $credential->scopes,
                ),
            );
            if ($tokens === null) {
                return new NotConnected($credential->id);
            }
            if ($tokens instanceof ProviderUnavailable) {
                return $tokens;
            }
            if ($tokens instanceof ProviderRefused) {
                $this->credentials->fail($credential->id, $tokens->reason, $now);

                return new Failing($credential->id);
            }
        }

        return new IssuedCredential(
            Kind::OAuth2,
            $tokens->accessToken,
            $tokens->expiresAt,
            $credential->grantedScopes,
            $credential->account,
        );
    }

    /**
     * New tokens: with the refresh token (the provider may give a new one; the old one stays
     * otherwise), or with the client again (client credentials).
     *
     * @param list<string> $scopes
     */
    private function renewed(
        ProviderDefinition $definition,
        string $clientId,
        string $secret,
        OAuthTokens $old,
        array $scopes,
    ): OAuthTokens|ProviderRefused|ProviderUnavailable {
        if ($definition->grant === Grant::ClientCredentials) {
            $answer = $this->oauth->clientCredentials($definition, $clientId, $secret, $scopes);
        } elseif ($old->refreshToken === null) {
            return new ProviderRefused(
                'the access token expired and the provider gave no refresh token: connect again',
            );
        } else {
            $answer = $this->oauth->refresh($definition, $clientId, $secret, $old->refreshToken);
        }
        if (!$answer instanceof TokenAnswer) {
            return $answer;
        }

        return new OAuthTokens(
            $answer->tokens->accessToken,
            $answer->tokens->expiresAt,
            $answer->tokens->refreshToken ?? $old->refreshToken,
        );
    }
}
