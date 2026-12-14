<?php

declare(strict_types=1);

namespace App\Application\ConfirmProviderDefinition\Component;

use App\Application\Common\Definitions;
use App\Application\ConfirmProviderDefinition\Data\ProviderToConfirm;
use App\Domain\Credentials;
use App\Domain\InvalidDefinition;
use App\Domain\Provider;
use App\Domain\ProviderDefinition;
use App\Domain\UnknownProvider;

/** The definition the files offer now, kept as the confirmed one. The store can be down: that throws. */
final readonly class Confirm
{
    public function __construct(private Definitions $definitions, private Credentials $credentials)
    {
    }

    public function __invoke(ProviderToConfirm $command): Provider|UnknownProvider|InvalidDefinition
    {
        $definition = $this->definitions->offered($command->provider);

        return $definition instanceof ProviderDefinition
            ? $this->credentials->confirmDefinition($definition)
            : $definition;
    }
}
