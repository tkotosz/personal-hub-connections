<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\OAuthClient;
use App\Domain\OAuthTokens;
use App\Domain\ProviderDefinition;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\TokenAnswer;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A provider's token address in memory, for the application tests: it accepts the codes and
 * refresh tokens it gave, and answers what a step tells it to (`refuseNext`, `downNext`). Each
 * token it gives is new (`access-1`, `refresh-1`, …) and lives `lifetime` seconds. What it was
 * asked is in `calls`.
 */
final class InMemoryOAuthClient implements OAuthClient
{
    /** @var list<list<mixed>> each call: its name, the token address, then the other arguments */
    public array $calls = [];

    /** @var list<string> the codes the provider would give the browser */
    public array $codes = [];

    public int $lifetime = 21600;

    /** @var list<string>|null the scopes the token answer says it granted; null: it does not say */
    public ?array $answerScopes = null;

    public ?string $account = 'Alex';

    public bool $rotatesRefreshTokens = true;

    private ProviderRefused|ProviderUnavailable|null $next = null;

    private int $given = 0;

    /** @var list<string> */
    private array $refreshTokens = [];

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function refuseNext(string $reason = 'invalid_grant'): void
    {
        $this->next = new ProviderRefused($reason);
    }

    public function downNext(): void
    {
        $this->next = new ProviderUnavailable('the provider answered 503');
    }

    public function exchangeCode(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        string $code,
        string $redirectUri,
        ?string $codeVerifier,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable {
        $this->calls[] = [
            'exchangeCode',
            $provider->tokenUrl,
            $clientId,
            $clientSecret,
            $code,
            $redirectUri,
            $codeVerifier,
        ];
        if (!in_array($code, $this->codes, true)) {
            return $this->next() ?? new ProviderRefused('invalid_grant');
        }

        return $this->next() ?? $this->answer(true);
    }

    public function refresh(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        string $refreshToken,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable {
        $this->calls[] = ['refresh', $provider->tokenUrl, $clientId, $clientSecret, $refreshToken];
        if (!in_array($refreshToken, $this->refreshTokens, true)) {
            return $this->next() ?? new ProviderRefused('invalid_grant');
        }

        return $this->next() ?? $this->answer($this->rotatesRefreshTokens);
    }

    public function clientCredentials(
        ProviderDefinition $provider,
        string $clientId,
        string $clientSecret,
        array $scopes,
    ): TokenAnswer|ProviderRefused|ProviderUnavailable {
        $this->calls[] = ['clientCredentials', $provider->tokenUrl, $clientId, $clientSecret, $scopes];

        return $this->next() ?? $this->answer(false);
    }

    private function next(): ProviderRefused|ProviderUnavailable|null
    {
        $next = $this->next;
        $this->next = null;

        return $next;
    }

    private function answer(bool $withRefreshToken): TokenAnswer
    {
        ++$this->given;
        $refresh = null;
        if ($withRefreshToken) {
            $refresh = "refresh-$this->given";
            $this->refreshTokens[] = $refresh;
        }

        return new TokenAnswer(
            new OAuthTokens("access-$this->given", $this->expiry(), $refresh),
            $this->answerScopes,
            $this->account,
        );
    }

    private function expiry(): DateTimeImmutable
    {
        return $this->clock->now()->modify("+$this->lifetime seconds");
    }
}
