<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ConfirmProviderDefinition\ConfirmProviderDefinition;
use App\Application\ConfirmProviderDefinition\Data\ProviderToConfirm;
use App\Application\ReadStatus\Data\StatusQuery;
use App\Application\ReadStatus\ReadModel\ConnectionsStatus;
use App\Application\ReadStatus\ReadModel\ProviderState;
use App\Application\ReadStatus\ReadStatus;
use App\Domain\Provider;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ConfirmProviderDefinition use case (features/confirm_provider_definition.feature). */
final class ConfirmProviderDefinitionContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner confirms the definition of :provider')]
    public function theOwnerConfirmsTheDefinitionOf(string $provider): void
    {
        $this->lastResult->value = $this->pipelines->run(
            ConfirmProviderDefinition::class,
            new ProviderToConfirm($provider),
        );
        Assert::isInstanceOf($this->lastResult->value, Provider::class);
    }

    #[Then(':provider shows a changed definition')]
    public function showsAChangedDefinition(string $provider): void
    {
        Assert::same($this->state($provider), ProviderState::DefinitionChanged);
    }

    #[Then(':provider is ready')]
    public function isReady(string $provider): void
    {
        Assert::same($this->state($provider), ProviderState::Ready);
    }

    #[Then('the token address in use for :provider is :url')]
    public function theTokenAddressInUseIs(string $provider, string $url): void
    {
        Assert::same($this->credentials->provider($provider)?->definition?->tokenUrl, $url);
    }

    private function state(string $provider): ?ProviderState
    {
        $status = $this->pipelines->run(ReadStatus::class, new StatusQuery());
        Assert::isInstanceOf($status, ConnectionsStatus::class);
        foreach ($status->providers as $view) {
            if ($view->key === $provider) {
                return $view->state;
            }
        }

        return null;
    }
}
