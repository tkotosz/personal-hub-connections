<?php

declare(strict_types=1);

namespace App\Application\DisconnectCredential\Component;

use App\Application\DisconnectCredential\Data\CredentialToDisconnect;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\UnknownCredential;

/**
 * The tokens or values forgotten, the grants kept (connecting again restores the services).
 * Nothing is revoked at the provider: a revoke there ends every authorization of the app for
 * the account (contract/connections.md). The store can be down: that throws.
 */
final readonly class Disconnect
{
    public function __construct(private Credentials $credentials)
    {
    }

    public function __invoke(CredentialToDisconnect $command): Credential|UnknownCredential
    {
        return $this->credentials->credential($command->id) === null
            ? new UnknownCredential($command->id)
            : $this->credentials->disconnect($command->id);
    }
}
