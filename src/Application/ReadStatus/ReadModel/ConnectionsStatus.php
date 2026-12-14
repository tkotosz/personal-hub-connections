<?php

declare(strict_types=1);

namespace App\Application\ReadStatus\ReadModel;

use App\Domain\Credential;

/** Every provider, every connection, and what went wrong collecting the services' files. */
final readonly class ConnectionsStatus
{
    /**
     * @param list<ProviderView> $providers by key
     * @param list<Credential> $credentials oldest first
     * @param list<string> $problems
     */
    public function __construct(public array $providers, public array $credentials, public array $problems)
    {
    }
}
