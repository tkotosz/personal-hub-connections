<?php

declare(strict_types=1);

namespace App\Application\ConnectCredential\Data;

/** The command: the oauth2 connection to connect. */
final readonly class CredentialToConnect
{
    public function __construct(public string $id)
    {
    }
}
