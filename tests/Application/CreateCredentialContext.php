<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateCredential\CreateCredential;
use App\Application\CreateCredential\Data\NewCredential;
use App\Domain\Credential;
use App\Domain\InvalidClient;
use App\Domain\InvalidName;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CreateCredential use case (features/create_credential.feature). */
final class CreateCredentialContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner makes the connection :name at :provider with the scopes :scopes')]
    public function theOwnerMakesTheConnectionWithTheScopes(string $name, string $provider, string $scopes): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CreateCredential::class,
            new NewCredential($provider, $name, explode(',', $scopes), 'client-1', 'secret-1'),
        );
    }

    #[When('the owner makes the connection :name at :provider')]
    public function theOwnerMakesTheConnection(string $name, string $provider): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CreateCredential::class,
            new NewCredential($provider, $name, [], 'client-1', 'secret-1'),
        );
    }

    #[When('the owner makes the connection :name at :provider with the client :id')]
    public function theOwnerMakesTheConnectionWithTheClient(string $name, string $provider, string $id): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CreateCredential::class,
            new NewCredential($provider, $name, ['read'], $id, 'secret-2'),
        );
    }

    #[When('the owner makes the connection :name at :provider without a client')]
    public function theOwnerMakesTheConnectionWithoutAClient(string $name, string $provider): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CreateCredential::class,
            new NewCredential($provider, $name, ['read']),
        );
    }

    #[Then('the connection is refused for its client')]
    public function theConnectionIsRefusedForItsClient(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidClient::class);
    }

    #[Then('it asks for the scopes :scopes')]
    public function itAsksForTheScopes(string $scopes): void
    {
        Assert::isInstanceOf($this->lastResult->value, Credential::class);
        Assert::same($this->lastResult->value->scopes, explode(',', $scopes));
    }

    #[Then('the connection is refused for its name')]
    public function theConnectionIsRefusedForItsName(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidName::class);
    }
}
