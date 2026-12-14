<?php

declare(strict_types=1);

namespace App\Application\DisconnectCredential\Data;

/** The command: the connection whose tokens or values are forgotten. */
final readonly class CredentialToDisconnect
{
    public function __construct(public string $id)
    {
    }
}
