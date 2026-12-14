<?php

declare(strict_types=1);

namespace App\Application\CreateCredential;

use App\Application\CreateCredential\Component\SaveCredential;
use App\Application\CreateCredential\Data\NewCredential;
use App\Domain\Credential;
use App\Domain\InvalidClient;
use App\Domain\InvalidDefinition;
use App\Domain\InvalidName;
use App\Domain\InvalidScopes;
use App\Domain\UnknownProvider;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a named connection made at a provider, to connect next. */
final readonly class CreateCredential
{
    /**
     * @return Pipeline<NewCredential, Credential,
     *     InvalidName|InvalidScopes|InvalidClient|UnknownProvider|InvalidDefinition|BrokenPipe>
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NewCredential::class, 'Create credential')
            ->pipe(SaveCredential::class);
    }
}
