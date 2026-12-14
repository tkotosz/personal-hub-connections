<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Domain\ClientAuth;
use App\Domain\OAuthClient;
use App\Domain\OAuthTokens;
use App\Domain\ProviderDefinition;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\Scopes;
use App\Domain\TokenAnswer;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * A provider's token address over HTTP (RFC 6749, section 4.1.3, 4.4 and 6), as its definition
 * says: the client in the form body or as HTTP Basic. The HTTP client given has no logger: no
 * request to a provider and no answer from one is ever logged (they carry the secrets). A 4xx is
 * the provider refusing (its reason: the error code it gives, never the rest of the answer); a
 * 5xx, a timeout or no connection is the provider unavailable.
 */
final readonly class HttpOAuthClient implements OAuthClient
{
    public function __construct(private HttpClientInterface $http, private ClockInterface $clock)
    {
    }

    public function exchangeCode(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        string $code,
        string $redirectUri,
        ?string $codeVerifier,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable {
        return $this->token($provider, $clientId, $clientSecret, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            ...($codeVerifier === null ? [] : ['code_verifier' => $codeVerifier]),
        ]);
    }

    public function refresh(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        string $refreshToken,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable {
        return $this->token($provider, $clientId, $clientSecret, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);
    }

    public function clientCredentials(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        array $scopes,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable {
        return $this->token($provider, $clientId, $clientSecret, [
            'grant_type' => 'client_credentials',
            ...($scopes === [] ? [] : ['scope' => implode($provider->scopeSeparator, $scopes)]),
        ]);
    }

    /** @param array<string, string> $form */
    private function token(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        array $form,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable {
        $headers = ['Accept' => 'application/json'];
        if ($provider->clientAuth === ClientAuth::Basic) {
            $headers['Authorization'] = 'Basic ' . base64_encode(
                rawurlencode($clientId) . ':' . rawurlencode($clientSecret),
            );
        } else {
            $form += ['client_id' => $clientId, 'client_secret' => $clientSecret];
        }
        try {
            $response = $this->http->request('POST', (string) $provider->tokenUrl, [
                'headers' => $headers,
                'body' => $form,
                // idle and total: the request runs while the connection's row is locked
                'timeout' => 15,
                'max_duration' => 20,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $exception) {
            return new ProviderUnavailable('no answer from the provider: ' . $exception::class);
        }
        try {
            $body = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $body = null;
        }
        $answer = is_array($body) ? $body : [];
        if ($status >= 500) {
            return new ProviderUnavailable("the provider answered $status");
        }
        if ($status >= 300) {
            return new ProviderRefused(self::reason($answer, $status));
        }
        $access = $answer['access_token'] ?? null;
        if (!is_string($access) || $access === '') {
            return new ProviderRefused('the provider gave no access token');
        }
        $refresh = $answer['refresh_token'] ?? null;
        $scope = $answer['scope'] ?? null;

        $scopes = match (true) {
            is_string($scope) => Scopes::parse($scope),
            is_array($scope) => array_values(array_filter($scope, is_string(...))),
            default => null,
        };

        return new TokenAnswer(
            new OAuthTokens($access, $this->expiry($answer), is_string($refresh) && $refresh !== '' ? $refresh : null),
            $scopes,
            $provider->account === null ? null : self::account($answer, $provider->account),
        );
    }

    /** @param array<array-key, mixed> $answer */
    private function expiry(array $answer): ?DateTimeImmutable
    {
        $in = $answer['expires_in'] ?? null;
        if (is_int($in) || (is_string($in) && ctype_digit($in))) {
            return $this->clock->now()->modify('+' . (int) $in . ' seconds');
        }
        $at = $answer['expires_at'] ?? null;
        if (is_int($at)) {
            return $this->clock->now()->setTimestamp($at)->setTimezone(new DateTimeZone('UTC'));
        }

        return null;
    }

    /** @param array<array-key, mixed> $answer */
    private static function account(array $answer, string $path): ?string
    {
        $value = $answer;
        foreach (explode('.', $path) as $name) {
            if (!is_array($value) || !array_key_exists($name, $value)) {
                return null;
            }
            $value = $value[$name];
        }

        return is_scalar($value) ? mb_substr((string) $value, 0, 200) : null;
    }

    /**
     * The provider's reason, from the error code it gives (`error`, or Strava's `errors` field
     * and code): short, printable, nothing else of the answer.
     *
     * @param array<array-key, mixed> $answer
     */
    private static function reason(array $answer, int $status): string
    {
        $parts = [];
        if (is_string($answer['error'] ?? null)) {
            $parts[] = $answer['error'];
        }
        foreach (is_array($answer['errors'] ?? null) ? $answer['errors'] : [] as $error) {
            if (is_array($error)) {
                $field = is_string($error['field'] ?? null) ? $error['field'] : '';
                $code = is_string($error['code'] ?? null) ? $error['code'] : '';
                $parts[] = trim("$field $code");
            }
        }
        $reason = implode('; ', array_filter($parts, static fn (string $part): bool => $part !== ''));
        $reason = implode(
            '',
            array_filter(str_split($reason), static fn (string $c): bool => ord($c) >= 0x20 && ord($c) < 0x7F),
        );

        return $reason === '' ? "the provider answered $status" : mb_substr($reason, 0, 200) . " ($status)";
    }
}
