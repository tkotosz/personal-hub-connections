<?php

declare(strict_types=1);

namespace App\Application\GetCredential;

use App\Application\GetCredential\Component\Issue;
use App\Application\GetCredential\Data\CredentialAsked;
use App\Application\GetCredential\Data\IssuedCredential;
use App\Domain\ClientMissing;
use App\Domain\Failing;
use App\Domain\NotConfirmed;
use App\Domain\NotConnected;
use App\Domain\NotGranted;
use App\Domain\NotNeeded;
use App\Domain\ProviderUnavailable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a service gets the current credential of the connection granted to it. */
final readonly class GetCredential
{
    /**
     * @return Pipeline<CredentialAsked, IssuedCredential,
     *     NotNeeded|NotGranted|NotConnected|Failing|ClientMissing|NotConfirmed
     *     |ProviderUnavailable|BrokenPipe>
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CredentialAsked::class, 'Get credential')
            ->pipe(Issue::class);
    }
}
