<?php

declare(strict_types=1);

namespace App\Application\ConfirmProviderDefinition\Data;

/** The command: the provider whose offered definition the owner confirms. */
final readonly class ProviderToConfirm
{
    public function __construct(public string $provider)
    {
    }
}
