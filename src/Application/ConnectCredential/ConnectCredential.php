<?php

declare(strict_types=1);

namespace App\Application\ConnectCredential;

use App\Application\ConnectCredential\Component\StartConnect;
use App\Application\ConnectCredential\Data\ConnectStarted;
use App\Application\ConnectCredential\Data\CredentialToConnect;
use App\Domain\ClientMissing;
use App\Domain\NotConfirmed;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\UnknownCredential;
use App\Domain\WrongKind;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an oauth2 connection's connect started (or, with client credentials, done). */
final readonly class ConnectCredential
{
    /**
     * @return Pipeline<CredentialToConnect, ConnectStarted,
     *     UnknownCredential|WrongKind|NotConfirmed|ClientMissing
     *     |ProviderRefused|ProviderUnavailable|BrokenPipe>
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CredentialToConnect::class, 'Connect credential')
            ->pipe(StartConnect::class);
    }
}
