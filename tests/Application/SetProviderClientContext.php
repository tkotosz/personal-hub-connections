<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SetProviderClient\Data\NewClient;
use App\Application\SetProviderClient\SetProviderClient;
use App\Domain\InvalidClient;
use App\Domain\WrongKind;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SetProviderClient use case (features/set_provider_client.feature). */
final class SetProviderClientContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner enters the client :id with secret :secret for :provider')]
    public function theOwnerEntersTheClient(string $id, string $secret, string $provider): void
    {
        $this->lastResult->value = $this->pipelines->run(
            SetProviderClient::class,
            new NewClient($provider, $id, $secret),
        );
    }

    #[Then(':provider has the client :id')]
    public function hasTheClient(string $provider, string $id): void
    {
        Assert::same($this->credentials->provider($provider)?->clientId, $id);
        Assert::same($this->credentials->clientSecret($provider), 's3cret');
    }

    #[Then(':provider has no client')]
    public function hasNoClient(string $provider): void
    {
        Assert::null($this->credentials->provider($provider)?->clientId);
    }

    #[Then('the client is refused')]
    public function theClientIsRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidClient::class);
    }

    #[Then('it is refused as the wrong kind of provider')]
    public function itIsRefusedAsTheWrongKind(): void
    {
        Assert::isInstanceOf($this->lastResult->value, WrongKind::class);
    }
}
