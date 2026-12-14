<?php

declare(strict_types=1);

namespace App\Application\Common;

use App\Domain\Catalog;
use App\Domain\Credentials;
use App\Domain\InvalidDefinition;
use App\Domain\Need;
use App\Domain\NotConfirmed;
use App\Domain\ProviderDefinition;
use App\Domain\UnknownProvider;
use RuntimeException;

/**
 * A provider's two definitions: the one the services' files give now (the catalog), and the
 * one the owner confirmed, which is the one used to reach the provider.
 */
final readonly class Definitions
{
    public function __construct(private Catalog $catalog, private Credentials $credentials)
    {
    }

    /** The definition the files give now. */
    public function offered(string $provider): ProviderDefinition|InvalidDefinition|UnknownProvider
    {
        return $this->catalog->providers()[$provider] ?? new UnknownProvider($provider);
    }

    /**
     * The definition the owner confirmed: the one connections uses.
     *
     * @throws RuntimeException the store is down
     */
    public function confirmed(string $provider): ProviderDefinition|NotConfirmed
    {
        return $this->credentials->provider($provider)->definition ?? new NotConfirmed($provider);
    }

    /**
     * The confirmed definition, else the one the files offer: what a connection of the
     * provider is made with (its kind) and shown with.
     *
     * @throws RuntimeException the store is down
     */
    public function known(string $provider): ProviderDefinition|InvalidDefinition|UnknownProvider
    {
        $confirmed = $this->confirmed($provider);

        return $confirmed instanceof ProviderDefinition ? $confirmed : $this->offered($provider);
    }

    /** What the service's file says it needs of the provider; null: it does not list it. */
    public function need(string $service, string $provider): ?Need
    {
        foreach ($this->catalog->needs() as $need) {
            if ($need->service === $service && $need->provider === $provider) {
                return $need;
            }
        }

        return null;
    }
}
