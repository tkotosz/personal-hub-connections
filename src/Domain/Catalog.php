<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the services' `connections.yaml` files say, as the platform collected them
 * (`var/connections/catalog.json`): the providers they define, what each service needs, and the
 * problems found while collecting. Read anew when the platform collects again.
 */
interface Catalog
{
    /** @return array<string, ProviderDefinition|InvalidDefinition> the providers by key */
    public function providers(): array;

    /** @return list<string> the services whose files define the provider */
    public function definedBy(string $provider): array;

    /** @return list<Need> */
    public function needs(): array;

    /** @return list<string> */
    public function problems(): array;
}
