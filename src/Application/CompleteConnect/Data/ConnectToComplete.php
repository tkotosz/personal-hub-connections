<?php

declare(strict_types=1);

namespace App\Application\CompleteConnect\Data;

/**
 * The command: what the provider sent the browser back with (the callback page passes it on):
 * the state, the code, and the scopes it says it granted (some providers say it only there).
 */
final readonly class ConnectToComplete
{
    public function __construct(public string $state, public string $code, public ?string $scope)
    {
    }
}
