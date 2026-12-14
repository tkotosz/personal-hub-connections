<?php

declare(strict_types=1);

namespace App\Application\GetCredential\Data;

/** The command: a service (identified by its token) asks for its credential of a provider. */
final readonly class CredentialAsked
{
    public function __construct(public string $service, public string $provider)
    {
    }
}
