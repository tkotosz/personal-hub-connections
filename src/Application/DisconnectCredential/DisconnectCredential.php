<?php

declare(strict_types=1);

namespace App\Application\DisconnectCredential;

use App\Application\DisconnectCredential\Component\Disconnect;
use App\Application\DisconnectCredential\Data\CredentialToDisconnect;
use App\Domain\Credential;
use App\Domain\UnknownCredential;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a connection disconnected, its grants kept. */
final readonly class DisconnectCredential
{
    /** @return Pipeline<CredentialToDisconnect, Credential, UnknownCredential|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CredentialToDisconnect::class, 'Disconnect credential')
            ->pipe(Disconnect::class);
    }
}
