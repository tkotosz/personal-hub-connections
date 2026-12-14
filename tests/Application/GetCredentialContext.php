<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GetCredential\Data\CredentialAsked;
use App\Application\GetCredential\Data\IssuedCredential;
use App\Application\GetCredential\GetCredential;
use App\Domain\Failing;
use App\Domain\NotConnected;
use App\Domain\NotGranted;
use App\Domain\NotNeeded;
use App\Domain\ProviderUnavailable;
use App\Infrastructure\InMemory\InMemoryCredentials;
use App\Infrastructure\InMemory\InMemoryOAuthClient;
use App\Infrastructure\InMemory\SettableClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the GetCredential use case (features/get_credential.feature). */
final class GetCredentialContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly InMemoryOAuthClient $oauth,
        private readonly SettableClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When(':service asks for its :provider credential')]
    public function asksForItsCredential(string $service, string $provider): void
    {
        $this->lastResult->value = $this->pipelines->run(
            GetCredential::class,
            new CredentialAsked($service, $provider),
        );
    }

    #[Then('it gets the access token :token')]
    public function itGetsTheAccessToken(string $token): void
    {
        Assert::isInstanceOf($this->lastResult->value, IssuedCredential::class);
        Assert::same($this->lastResult->value->accessToken, $token);
    }

    #[Then(':name was last used now')]
    public function wasLastUsedNow(string $name): void
    {
        Assert::eq(ConnectionsContext::find($this->credentials, $name)->lastUsedAt, $this->clock->now());
    }

    #[Then('the provider was asked with the refresh token :token')]
    public function theProviderWasAskedWithTheRefreshToken(string $token): void
    {
        $refreshes = array_values(
            array_filter($this->oauth->calls, static fn (array $call): bool => $call[0] === 'refresh'),
        );
        Assert::same($refreshes[0][4] ?? null, $token);
    }

    #[Then('the provider refreshed once')]
    public function theProviderRefreshedOnce(): void
    {
        Assert::same($this->credentials->refreshes, 1);
    }

    #[Then('the provider was asked at :url')]
    public function theProviderWasAskedAt(string $url): void
    {
        $refreshes = array_values(
            array_filter($this->oauth->calls, static fn (array $call): bool => $call[0] === 'refresh'),
        );
        Assert::same($refreshes[0][1] ?? null, $url);
    }

    #[Then('it is told the connection is failing')]
    public function itIsToldTheConnectionIsFailing(): void
    {
        Assert::isInstanceOf($this->lastResult->value, Failing::class);
    }

    #[Then('the owner is notified once that :name stopped working')]
    public function theOwnerIsNotifiedOnce(string $name): void
    {
        $titles = array_column($this->credentials->notices, 'title');
        Assert::same($titles, ["$name stopped working"]);
    }

    #[Then('it is told to try again later')]
    public function itIsToldToTryAgainLater(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ProviderUnavailable::class);
    }

    #[Then('it is told the provider is not needed')]
    public function itIsToldTheProviderIsNotNeeded(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotNeeded::class);
    }

    #[Then('it is told nothing is granted')]
    public function itIsToldNothingIsGranted(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotGranted::class);
    }

    #[Then('it is told the connection is not connected')]
    public function itIsToldTheConnectionIsNotConnected(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotConnected::class);
    }

    #[Then('it gets the field :field with :value')]
    public function itGetsTheField(string $field, string $value): void
    {
        Assert::isInstanceOf($this->lastResult->value, IssuedCredential::class);
        Assert::same($this->lastResult->value->fields[$field] ?? null, $value);
    }

    #[Then('it gets the header :header with :value')]
    public function itGetsTheHeader(string $header, string $value): void
    {
        Assert::isInstanceOf($this->lastResult->value, IssuedCredential::class);
        Assert::same($this->lastResult->value->headers[$header] ?? null, $value);
    }
}
