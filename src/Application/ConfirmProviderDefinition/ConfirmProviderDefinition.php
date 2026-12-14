<?php

declare(strict_types=1);

namespace App\Application\ConfirmProviderDefinition;

use App\Application\ConfirmProviderDefinition\Component\Confirm;
use App\Application\ConfirmProviderDefinition\Data\ProviderToConfirm;
use App\Domain\InvalidDefinition;
use App\Domain\Provider;
use App\Domain\UnknownProvider;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a changed provider definition confirmed by the owner, used from now on. */
final readonly class ConfirmProviderDefinition
{
    /** @return Pipeline<ProviderToConfirm, Provider, UnknownProvider|InvalidDefinition|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ProviderToConfirm::class, 'Confirm provider definition')
            ->pipe(Confirm::class);
    }
}
