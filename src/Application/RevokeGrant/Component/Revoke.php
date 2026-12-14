<?php

declare(strict_types=1);

namespace App\Application\RevokeGrant\Component;

use App\Application\RevokeGrant\Data\GrantToRevoke;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\NoSuchGrant;
use App\Domain\UnknownCredential;

/** The grant ended, when there is one. The store can be down: that throws. */
final readonly class Revoke
{
    public function __construct(private Credentials $credentials)
    {
    }

    public function __invoke(GrantToRevoke $command): Credential|UnknownCredential|NoSuchGrant
    {
        $credential = $this->credentials->credential($command->id);
        if ($credential === null) {
            return new UnknownCredential($command->id);
        }
        if (!in_array($command->service, $credential->grants, true)) {
            return new NoSuchGrant($command->id, $command->service);
        }

        return $this->credentials->revoke($credential->id, $command->service);
    }
}
