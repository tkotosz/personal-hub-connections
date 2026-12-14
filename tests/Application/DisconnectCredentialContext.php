<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DisconnectCredential\Data\CredentialToDisconnect;
use App\Application\DisconnectCredential\DisconnectCredential;
use App\Infrastructure\InMemory\InMemoryCredentials;
use App\Infrastructure\InMemory\InMemoryOAuthClient;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the DisconnectCredential use case (features/disconnect_credential.feature). */
final class DisconnectCredentialContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly InMemoryOAuthClient $oauth,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner disconnects :name')]
    public function theOwnerDisconnects(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(
            DisconnectCredential::class,
            new CredentialToDisconnect(ConnectionsContext::find($this->credentials, $name)->id),
        );
    }

    #[Then('nothing was revoked at the provider')]
    public function nothingWasRevokedAtTheProvider(): void
    {
        // the provider was asked only to exchange the code: no other request (connections has no revoke)
        Assert::same(array_column($this->oauth->calls, 0), ['exchangeCode']);
    }
}
