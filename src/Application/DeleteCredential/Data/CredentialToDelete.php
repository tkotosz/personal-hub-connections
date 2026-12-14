<?php

declare(strict_types=1);

namespace App\Application\DeleteCredential\Data;

/** The command: the connection to delete. */
final readonly class CredentialToDelete
{
    public function __construct(public string $id)
    {
    }
}
