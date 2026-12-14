<?php

declare(strict_types=1);

namespace App\Application\SetCredentialClient;

use App\Application\SetCredentialClient\Component\SaveClient;
use App\Application\SetCredentialClient\Data\ClientToSet;
use App\Domain\Credential;
use App\Domain\InvalidClient;
use App\Domain\UnknownCredential;
use App\Domain\WrongKind;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an oauth2 connection's client replaced. */
final readonly class SetCredentialClient
{
    /** @return Pipeline<ClientToSet, Credential, UnknownCredential|WrongKind|InvalidClient|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ClientToSet::class, 'Set credential client')
            ->pipe(SaveClient::class);
    }
}
