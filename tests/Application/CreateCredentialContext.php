<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateCredential\CreateCredential;
use App\Application\CreateCredential\Data\NewCredential;
use App\Domain\Credential;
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
            new NewCredential($provider, $name, explode(',', $scopes)),
        );
    }

    #[When('the owner makes the connection :name at :provider')]
    public function theOwnerMakesTheConnection(string $name, string $provider): void
    {
        $this->lastResult->value = $this->pipelines->run(
            CreateCredential::class,
            new NewCredential($provider, $name, []),
        );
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
