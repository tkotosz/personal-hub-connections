<?php

declare(strict_types=1);

namespace App\Application\GrantCredential;

use App\Application\GrantCredential\Component\Grant;
use App\Application\GrantCredential\Data\GrantToGive;
use App\Domain\Credential;
use App\Domain\MissingScopes;
use App\Domain\NotNeeded;
use App\Domain\UnknownCredential;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a connection granted to a service that needs its provider. */
final readonly class GrantCredential
{
    /** @return Pipeline<GrantToGive, Credential, UnknownCredential|NotNeeded|MissingScopes|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GrantToGive::class, 'Grant credential')
            ->pipe(Grant::class);
    }
}
