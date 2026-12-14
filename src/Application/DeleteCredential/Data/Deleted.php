<?php

declare(strict_types=1);

namespace App\Application\DeleteCredential\Data;

/** The connection is gone, with its secrets and its grants. */
final readonly class Deleted
{
    public function __construct(public string $id)
    {
    }
}
