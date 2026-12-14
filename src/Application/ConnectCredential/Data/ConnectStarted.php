<?php

declare(strict_types=1);

namespace App\Application\ConnectCredential\Data;

use App\Domain\Credential;

/**
 * Where the connect stands: with the login page's address, the browser goes there next (the
 * provider sends it back to the callback page); without, the connection is connected already
 * (client credentials).
 */
final readonly class ConnectStarted
{
    public function __construct(public Credential $credential, public ?string $authorizeUrl)
    {
    }
}
