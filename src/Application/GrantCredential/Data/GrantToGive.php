<?php

declare(strict_types=1);

namespace App\Application\GrantCredential\Data;

/** The command: the connection to grant, and the service (by name) to grant it to. */
final readonly class GrantToGive
{
    public function __construct(public string $id, public string $service)
    {
    }
}
