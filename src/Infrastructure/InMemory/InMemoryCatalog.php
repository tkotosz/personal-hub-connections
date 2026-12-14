<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Catalog;
use App\Domain\InvalidDefinition;
use App\Domain\Need;
use App\Domain\ProviderDefinition;

/** The catalog in memory, for the application tests: providers offered and needs, set by the steps. */
final class InMemoryCatalog implements Catalog
{
    /** @var array<string, ProviderDefinition|InvalidDefinition> */
    public array $providers = [];

    /** @var array<string, list<string>> */
    public array $definedBy = [];

    /** @var list<Need> */
    public array $needs = [];

    /** @var list<string> */
    public array $problems = [];

    /** @param array<array-key, mixed> $raw */
    public function offer(string $service, string $key, array $raw): void
    {
        $this->providers[$key] = ProviderDefinition::from($key, $raw, false);
        $this->definedBy[$key] = [...($this->definedBy[$key] ?? []), $service];
    }

    /** @param list<string> $scopes */
    public function need(string $service, string $provider, array $scopes = []): void
    {
        $this->needs[] = new Need($service, $provider, $scopes);
    }

    public function providers(): array
    {
        return $this->providers;
    }

    public function definedBy(string $provider): array
    {
        return $this->definedBy[$provider] ?? [];
    }

    public function needs(): array
    {
        return $this->needs;
    }

    public function problems(): array
    {
        return $this->problems;
    }
}
