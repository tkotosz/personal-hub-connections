<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GrantCredential\Data\GrantToGive;
use App\Application\GrantCredential\GrantCredential;
use App\Domain\MissingScopes;
use App\Domain\NotNeeded;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the GrantCredential use case (features/grant_credential.feature). */
final class GrantCredentialContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner grants :name to :service')]
    public function theOwnerGrants(string $name, string $service): void
    {
        $this->lastResult->value = $this->pipelines->run(
            GrantCredential::class,
            new GrantToGive(ConnectionsContext::find($this->credentials, $name)->id, $service),
        );
    }

    #[Then('the grant is refused for the missing scope :scope')]
    public function theGrantIsRefusedForTheMissingScope(string $scope): void
    {
        Assert::isInstanceOf($this->lastResult->value, MissingScopes::class);
        Assert::same($this->lastResult->value->scopes, [$scope]);
    }

    #[Then('the grant is refused as not needed')]
    public function theGrantIsRefusedAsNotNeeded(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotNeeded::class);
    }
}
