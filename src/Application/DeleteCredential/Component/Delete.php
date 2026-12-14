<?php

declare(strict_types=1);

namespace App\Application\DeleteCredential\Component;

use App\Application\DeleteCredential\Data\CredentialToDelete;
use App\Application\DeleteCredential\Data\Deleted;
use App\Domain\Credentials;
use App\Domain\UnknownCredential;

/**
 * The connection deleted for good (it holds secrets: no soft delete, no restore), its grants
 * revoked. Nothing is revoked at the provider. The store can be down: that throws.
 */
final readonly class Delete
{
    public function __construct(private Credentials $credentials)
    {
    }

    public function __invoke(CredentialToDelete $command): Deleted|UnknownCredential
    {
        if ($this->credentials->credential($command->id) === null) {
            return new UnknownCredential($command->id);
        }
        $this->credentials->delete($command->id);

        return new Deleted($command->id);
    }
}
