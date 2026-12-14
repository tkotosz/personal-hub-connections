<?php

declare(strict_types=1);

namespace App\Application\ConnectCredential\Component;

use App\Application\Common\Definitions;
use App\Application\ConnectCredential\Data\ConnectStarted;
use App\Application\ConnectCredential\Data\CredentialToConnect;
use App\Domain\CallbackAddress;
use App\Domain\ClientMissing;
use App\Domain\Credentials;
use App\Domain\Grant;
use App\Domain\Kind;
use App\Domain\NotConfirmed;
use App\Domain\OAuthClient;
use App\Domain\PendingConnect;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\RandomTokens;
use App\Domain\TokenAnswer;
use App\Domain\UnknownCredential;
use App\Domain\WrongKind;
use Psr\Clock\ClockInterface;

/**
 * An oauth2 connect started with the confirmed definition and the client. Authorization code:
 * a one-use `state` (kept hashed, 10 minutes) and, with PKCE, a verifier; the login page's
 * address made with them and the callback address of connections' own setting. Client
 * credentials: the first token got now. The store can be down: that throws.
 */
final readonly class StartConnect
{
    public const int MINUTES = 10;

    public function __construct(
        private Credentials $credentials,
        private Definitions $definitions,
        private OAuthClient $oauth,
        private RandomTokens $random,
        private CallbackAddress $callback,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        CredentialToConnect $command,
    ): ConnectStarted|UnknownCredential|WrongKind|NotConfirmed|ClientMissing|ProviderRefused|ProviderUnavailable {
        $credential = $this->credentials->credential($command->id);
        if ($credential === null) {
            return new UnknownCredential($command->id);
        }
        if ($credential->kind !== Kind::OAuth2) {
            return new WrongKind($credential->provider, Kind::OAuth2->value);
        }
        $definition = $this->definitions->confirmed($credential->provider);
        if ($definition instanceof NotConfirmed) {
            return $definition;
        }
        $clientId = $this->credentials->provider($credential->provider)?->clientId;
        $secret = $this->credentials->clientSecret($credential->provider);
        if ($clientId === null || $secret === null) {
            return new ClientMissing($credential->provider);
        }
        $now = $this->clock->now();

        if ($definition->grant === Grant::ClientCredentials) {
            $answer = $this->oauth->clientCredentials($definition, $clientId, $secret, $credential->scopes);
            if (!$answer instanceof TokenAnswer) {
                return $answer;
            }

            return new ConnectStarted($this->credentials->connect(
                $credential->id,
                $answer->tokens,
                $answer->scopes ?? $credential->scopes,
                $answer->account,
                $now,
            ), null);
        }

        $state = $this->random->token();
        $verifier = $definition->pkce ? $this->random->token() : null;
        $this->credentials->rememberConnect(new PendingConnect(
            hash('sha256', $state),
            $credential->id,
            $verifier,
            $now->modify('+' . self::MINUTES . ' minutes'),
        ));
        $params = [
            ...$definition->authorizeParams,
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $this->callback->url,
            'scope' => implode($definition->scopeSeparator, $credential->scopes),
            'state' => $state,
        ];
        if ($verifier !== null) {
            $params['code_challenge'] = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $params['code_challenge_method'] = 'S256';
        }
        $address = (string) $definition->authorizeUrl;

        return new ConnectStarted(
            $credential,
            $address . (str_contains($address, '?') ? '&' : '?') . http_build_query(
                $params,
                '',
                '&',
                PHP_QUERY_RFC3986,
            ),
        );
    }
}
