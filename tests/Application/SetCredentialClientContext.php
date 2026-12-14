<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SetCredentialClient\Data\ClientToSet;
use App\Application\SetCredentialClient\SetCredentialClient;
use App\Domain\Credential;
use App\Domain\InvalidClient;
use App\Domain\WrongKind;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SetCredentialClient use case (features/set_credential_client.feature). */
final class SetCredentialClientContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner gives :name the client :id with secret :secret')]
    public function theOwnerGivesTheClient(string $name, string $id, string $secret): void
    {
        $this->lastResult->value = $this->pipelines->run(
            SetCredentialClient::class,
            new ClientToSet(ConnectionsContext::find($this->credentials, $name)->id, $id, $secret),
        );
    }

    #[Then('its client secret is :secret')]
    public function itsClientSecretIs(string $secret): void
    {
        $credential = $this->lastResult->value;
        Assert::isInstanceOf($credential, Credential::class);
        Assert::same($this->credentials->clientSecret($credential->id), $secret);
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
