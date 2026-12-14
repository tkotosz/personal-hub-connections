<?php

declare(strict_types=1);

namespace App\Application\RevokeGrant\Data;

/** The command: the connection, and the service whose grant of it ends. */
final readonly class GrantToRevoke
{
    public function __construct(public string $id, public string $service)
    {
    }
}
