<?php

declare(strict_types=1);

namespace App\Application\GrantCredential\Component;

use App\Application\Common\Definitions;
use App\Application\GrantCredential\Data\GrantToGive;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\MissingScopes;
use App\Domain\NotNeeded;
use App\Domain\UnknownCredential;

/**
 * The grant given when the service's file lists the provider and the connection has every
 * scope the service needs (asked for, before it is connected; granted, after). It replaces the
 * service's grant of another connection of the provider. The store can be down: that throws.
 */
final readonly class Grant
{
    public function __construct(private Credentials $credentials, private Definitions $definitions)
    {
    }

    public function __invoke(GrantToGive $command): Credential|UnknownCredential|NotNeeded|MissingScopes
    {
        $credential = $this->credentials->credential($command->id);
        if ($credential === null) {
            return new UnknownCredential($command->id);
        }
        $need = $this->definitions->need($command->service, $credential->provider);
        if ($need === null) {
            return new NotNeeded($command->service, $credential->provider);
        }
        $lacks = $credential->lacks($need->scopes);
        if ($lacks !== []) {
            return new MissingScopes($command->service, $lacks);
        }

        return $this->credentials->grant($credential->id, $command->service);
    }
}
