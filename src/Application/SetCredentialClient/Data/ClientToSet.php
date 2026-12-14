<?php

declare(strict_types=1);

namespace App\Application\SetCredentialClient\Data;

/** The command: an oauth2 connection's new client (the app at its provider), its id and secret as typed. */
final readonly class ClientToSet
{
    public function __construct(public string $id, public string $clientId, public string $clientSecret)
    {
    }
}
