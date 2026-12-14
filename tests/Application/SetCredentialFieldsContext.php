<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SetCredentialFields\Data\FieldsToSet;
use App\Application\SetCredentialFields\SetCredentialFields;
use App\Domain\Credential;
use App\Domain\InvalidFields;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SetCredentialFields use case (features/set_credential_fields.feature). */
final class SetCredentialFieldsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner enters the value :value for :field of :name, expiring on :date')]
    public function theOwnerEntersTheValueExpiring(string $value, string $field, string $name, string $date): void
    {
        $this->lastResult->value = $this->pipelines->run(SetCredentialFields::class, new FieldsToSet(
            ConnectionsContext::find($this->credentials, $name)->id,
            [$field => $value],
            ConnectionsContext::utc($date . 'T00:00:00Z'),
        ));
    }

    #[When('the owner enters the value :value for :field of :name')]
    public function theOwnerEntersTheValue(string $value, string $field, string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(SetCredentialFields::class, new FieldsToSet(
            ConnectionsContext::find($this->credentials, $name)->id,
            [$field => $value],
            null,
        ));
    }

    #[Then('it expires on :date')]
    public function itExpiresOn(string $date): void
    {
        Assert::isInstanceOf($this->lastResult->value, Credential::class);
        Assert::same($this->lastResult->value->expiresAt?->format('Y-m-d'), $date);
    }

    #[Then('its field :field is set but not shown')]
    public function itsFieldIsSetButNotShown(string $field): void
    {
        Assert::isInstanceOf($this->lastResult->value, Credential::class);
        Assert::same($this->lastResult->value->secretFieldsSet, [$field]);
        Assert::same($this->lastResult->value->plainFields, []);
    }

    #[Then('the values are refused')]
    public function theValuesAreRefused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidFields::class);
    }
}
