<?php

declare(strict_types=1);

namespace App\Application\CompleteConnect;

use App\Application\CompleteConnect\Component\ExchangeCode;
use App\Application\CompleteConnect\Data\ConnectToComplete;
use App\Domain\ClientMissing;
use App\Domain\Credential;
use App\Domain\NotConfirmed;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\UnknownCredential;
use App\Domain\UnknownState;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner back from the provider's login page, the connection connected. */
final readonly class CompleteConnect
{
    /**
     * @return Pipeline<ConnectToComplete, Credential,
     *     UnknownState|UnknownCredential|NotConfirmed|ClientMissing
     *     |ProviderRefused|ProviderUnavailable|BrokenPipe>
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ConnectToComplete::class, 'Complete connect')
            ->pipe(ExchangeCode::class);
    }
}
