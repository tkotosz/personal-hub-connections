<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RevokeGrant\Data\GrantToRevoke;
use App\Application\RevokeGrant\RevokeGrant;
use App\Domain\NoSuchGrant;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RevokeGrant use case (features/revoke_grant.feature). */
final class RevokeGrantContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner revokes the grant of :name to :service')]
    public function theOwnerRevokesTheGrant(string $name, string $service): void
    {
        $this->lastResult->value = $this->pipelines->run(
            RevokeGrant::class,
            new GrantToRevoke(ConnectionsContext::find($this->credentials, $name)->id, $service),
        );
    }

    #[Then('the revoke is refused as not granted')]
    public function theRevokeIsRefusedAsNotGranted(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoSuchGrant::class);
    }
}
