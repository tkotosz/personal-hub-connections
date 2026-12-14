<?php

declare(strict_types=1);

namespace App\Application\SetProviderClient;

use App\Application\SetProviderClient\Component\SaveClient;
use App\Application\SetProviderClient\Data\NewClient;
use App\Domain\InvalidClient;
use App\Domain\InvalidDefinition;
use App\Domain\Provider;
use App\Domain\UnknownProvider;
use App\Domain\WrongKind;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an oauth2 provider's client entered, its definition confirmed with it. */
final readonly class SetProviderClient
{
    /** @return Pipeline<NewClient, Provider, InvalidClient|UnknownProvider|InvalidDefinition|WrongKind|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewClient::class, 'Set provider client')
            ->pipe(SaveClient::class);
    }
}
