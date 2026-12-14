<?php

declare(strict_types=1);

namespace App\Application\RevokeGrant;

use App\Application\RevokeGrant\Component\Revoke;
use App\Application\RevokeGrant\Data\GrantToRevoke;
use App\Domain\Credential;
use App\Domain\NoSuchGrant;
use App\Domain\UnknownCredential;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a service's grant of a connection ended (it gets no credential within 5 minutes). */
final readonly class RevokeGrant
{
    /** @return Pipeline<GrantToRevoke, Credential, UnknownCredential|NoSuchGrant|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GrantToRevoke::class, 'Revoke grant')
            ->pipe(Revoke::class);
    }
}
