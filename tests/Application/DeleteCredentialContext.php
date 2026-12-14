<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DeleteCredential\Data\CredentialToDelete;
use App\Application\DeleteCredential\DeleteCredential;
use App\Domain\UnknownCredential;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the DeleteCredential use case (features/delete_credential.feature). */
final class DeleteCredentialContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner deletes :name')]
    public function theOwnerDeletes(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(
            DeleteCredential::class,
            new CredentialToDelete(ConnectionsContext::find($this->credentials, $name)->id),
        );
    }

    #[When('the owner deletes a connection that does not exist')]
    public function theOwnerDeletesAConnectionThatDoesNotExist(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            DeleteCredential::class,
            new CredentialToDelete('01a2f5c6-0000-7000-8000-000000000000'),
        );
    }

    #[Then('there is no connection :name')]
    public function thereIsNoConnection(string $name): void
    {
        Assert::same(array_filter($this->credentials->all(), static fn ($c): bool => $c->name === $name), []);
    }

    #[Then(':service has no connection of :provider')]
    public function hasNoConnectionOf(string $service, string $provider): void
    {
        Assert::null($this->credentials->grantedTo($service, $provider));
    }

    #[Then('it is refused as an unknown connection')]
    public function itIsRefusedAsAnUnknownConnection(): void
    {
        Assert::isInstanceOf($this->lastResult->value, UnknownCredential::class);
    }
}
