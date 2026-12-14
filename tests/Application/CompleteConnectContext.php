<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CompleteConnect\CompleteConnect;
use App\Application\CompleteConnect\Data\ConnectToComplete;
use App\Application\ConnectCredential\ConnectCredential;
use App\Application\ConnectCredential\Data\ConnectStarted;
use App\Application\ConnectCredential\Data\CredentialToConnect;
use App\Domain\Credential;
use App\Domain\ProviderRefused;
use App\Domain\UnknownState;
use App\Infrastructure\InMemory\InMemoryCredentials;
use App\Infrastructure\InMemory\InMemoryOAuthClient;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CompleteConnect use case (features/complete_connect.feature). */
final class CompleteConnectContext implements Context
{
    private string $state = '';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly InMemoryOAuthClient $oauth,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner started connecting :name')]
    public function theOwnerStartedConnecting(string $name): void
    {
        $started = $this->pipelines->run(
            ConnectCredential::class,
            new CredentialToConnect(ConnectionsContext::find($this->credentials, $name)->id),
        );
        Assert::isInstanceOf($started, ConnectStarted::class);
        $this->state = ConnectionsContext::state((string) $started->authorizeUrl);
        $this->oauth->codes[] = 'code-ok';
    }

    #[Given('the provider sent the owner back with a code')]
    public function theProviderSentTheOwnerBack(): void
    {
        $this->theProviderSendsTheOwnerBackWithACode();
        Assert::isInstanceOf($this->lastResult->value, Credential::class);
    }

    #[When('the provider sends the owner back with a code')]
    public function theProviderSendsTheOwnerBackWithACode(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CompleteConnect::class,
            new ConnectToComplete($this->state, 'code-ok', null),
        );
    }

    #[When('the provider sends the owner back with a code and the scopes :scopes')]
    public function theProviderSendsTheOwnerBackWithTheScopes(string $scopes): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CompleteConnect::class,
            new ConnectToComplete($this->state, 'code-ok', $scopes),
        );
    }

    #[When('the provider sends the owner back with a code it does not accept')]
    public function theProviderSendsTheOwnerBackWithABadCode(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CompleteConnect::class,
            new ConnectToComplete($this->state, 'code-bad', null),
        );
    }

    #[Then('it has the scopes :scopes')]
    public function itHasTheScopes(string $scopes): void
    {
        Assert::isInstanceOf($this->lastResult->value, Credential::class);
        Assert::same($this->lastResult->value->grantedScopes, explode(',', $scopes));
    }

    #[Then('its account is :account')]
    public function itsAccountIs(string $account): void
    {
        Assert::isInstanceOf($this->lastResult->value, Credential::class);
        Assert::same($this->lastResult->value->account, $account);
    }

    #[Then('the connect is refused as not waiting')]
    public function theConnectIsRefusedAsNotWaiting(): void
    {
        Assert::isInstanceOf($this->lastResult->value, UnknownState::class);
    }

    #[Then('the connect is refused by the provider')]
    public function theConnectIsRefusedByTheProvider(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ProviderRefused::class);
    }
}
