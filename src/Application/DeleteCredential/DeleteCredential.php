<?php

declare(strict_types=1);

namespace App\Application\DeleteCredential;

use App\Application\DeleteCredential\Component\Delete;
use App\Application\DeleteCredential\Data\CredentialToDelete;
use App\Application\DeleteCredential\Data\Deleted;
use App\Domain\UnknownCredential;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a connection deleted, with its secrets and grants. */
final readonly class DeleteCredential
{
    /** @return Pipeline<CredentialToDelete, Deleted, UnknownCredential|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CredentialToDelete::class, 'Delete credential')
            ->pipe(Delete::class);
    }
}
