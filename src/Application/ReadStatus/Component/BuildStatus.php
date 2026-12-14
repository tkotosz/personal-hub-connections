<?php

declare(strict_types=1);

namespace App\Application\ReadStatus\Component;

use App\Application\ReadStatus\Data\StatusQuery;
use App\Application\ReadStatus\ReadModel\ConnectionsStatus;
use App\Application\ReadStatus\ReadModel\NeedView;
use App\Application\ReadStatus\ReadModel\ProviderState;
use App\Application\ReadStatus\ReadModel\ProviderView;
use App\Domain\Catalog;
use App\Domain\Credentials;
use App\Domain\InvalidDefinition;
use App\Domain\Kind;
use App\Domain\Provider;
use App\Domain\ProviderDefinition;

/**
 * The status put together from the catalog (what the files offer and need) and the store (what
 * the owner confirmed, entered and connected). A provider is listed when a file defines or
 * needs it, or connections has stored it. The store can be down: that throws.
 */
final readonly class BuildStatus
{
    public function __construct(private Catalog $catalog, private Credentials $credentials)
    {
    }

    public function __invoke(StatusQuery $query): ConnectionsStatus
    {
        $credentials = $this->credentials->all();
        $stored = [];
        foreach ($this->credentials->providers() as $provider) {
            $stored[$provider->key] = $provider;
        }
        $offered = $this->catalog->providers();
        $needs = [];
        foreach ($this->catalog->needs() as $need) {
            $granted = null;
            foreach ($credentials as $credential) {
                if ($credential->provider === $need->provider && in_array($need->service, $credential->grants, true)) {
                    $granted = $credential->id;
                }
            }
            $needs[$need->provider][] = new NeedView($need->service, $need->scopes, $granted);
        }
        $keys = array_unique([...array_keys($offered), ...array_keys($stored), ...array_keys($needs)]);
        sort($keys);
        $providers = [];
        foreach ($keys as $key) {
            $providers[] = $this->provider($key, $stored[$key] ?? null, $offered[$key] ?? null, $needs[$key] ?? []);
        }

        return new ConnectionsStatus($providers, $credentials, $this->catalog->problems());
    }

    /** @param list<NeedView> $needs */
    private function provider(
        string $key,
        ?Provider $stored,
        ProviderDefinition|InvalidDefinition|null $offered,
        array $needs,
    ): ProviderView {
        $confirmed = $stored?->definition;
        $valid = $offered instanceof ProviderDefinition ? $offered : null;
        $problem = $offered instanceof InvalidDefinition ? $offered->reason : null;
        if ($offered === null && $confirmed === null) {
            $problem = 'no service defines this provider';
        }
        $state = match (true) {
            $confirmed === null && $valid === null => ProviderState::Invalid,
            $confirmed === null => ProviderState::Unconfirmed,
            $valid === null && $offered !== null => ProviderState::DefinitionChanged,
            $valid !== null && !$valid->equals($confirmed) => ProviderState::DefinitionChanged,
            $confirmed->kind === Kind::OAuth2 && $stored->clientId === null => ProviderState::ClientMissing,
            default => ProviderState::Ready,
        };

        return new ProviderView(
            $key,
            $state,
            $confirmed ?? $valid,
            $confirmed !== null && $valid !== null && !$valid->equals($confirmed) ? $valid : null,
            $problem,
            $this->catalog->definedBy($key),
            $stored?->clientId,
            $stored?->clientSetAt,
            $needs,
        );
    }
}
