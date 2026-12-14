<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReadStatus\Data\StatusQuery;
use App\Application\ReadStatus\ReadModel\ConnectionsStatus;
use App\Application\ReadStatus\ReadModel\ProviderView;
use App\Application\ReadStatus\ReadStatus;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ReadStatus use case (features/read_status.feature). */
final class ReadStatusContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner reads the status')]
    public function theOwnerReadsTheStatus(): void
    {
        $this->lastResult->value = $this->pipelines->run(ReadStatus::class, new StatusQuery());
    }

    #[Then('the provider :key is :state')]
    public function theProviderIs(string $key, string $state): void
    {
        Assert::same($this->provider($key)->state->value, $state);
    }

    #[Then('the need of :service for :provider has :name')]
    public function theNeedHas(string $service, string $provider, string $name): void
    {
        Assert::same($this->need($service, $provider), ConnectionsContext::find($this->credentials, $name)->id);
    }

    #[Then('the need of :service for :provider has nothing granted')]
    public function theNeedHasNothingGranted(string $service, string $provider): void
    {
        Assert::null($this->need($service, $provider));
    }

    private function provider(string $key): ProviderView
    {
        Assert::isInstanceOf($this->lastResult->value, ConnectionsStatus::class);
        foreach ($this->lastResult->value->providers as $view) {
            if ($view->key === $key) {
                return $view;
            }
        }
        throw new LogicException("No provider $key");
    }

    private function need(string $service, string $provider): ?string
    {
        foreach ($this->provider($provider)->needs as $need) {
            if ($need->service === $service) {
                return $need->credentialId;
            }
        }
        throw new LogicException("No need of $service");
    }
}
