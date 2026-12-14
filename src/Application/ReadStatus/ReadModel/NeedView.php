<?php

declare(strict_types=1);

namespace App\Application\ReadStatus\ReadModel;

/** A service's need of a provider, and the connection granted for it (null: none). */
final readonly class NeedView
{
    /** @param list<string> $scopes */
    public function __construct(public string $service, public array $scopes, public ?string $credentialId)
    {
    }
}
