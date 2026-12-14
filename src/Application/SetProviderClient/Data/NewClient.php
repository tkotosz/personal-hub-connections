<?php

declare(strict_types=1);

namespace App\Application\SetProviderClient\Data;

/** The command: the app registered at an oauth2 provider, its id and secret as typed. */
final readonly class NewClient
{
    public function __construct(public string $provider, public string $clientId, public string $clientSecret)
    {
    }
}
