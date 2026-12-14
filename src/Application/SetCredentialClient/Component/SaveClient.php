<?php

declare(strict_types=1);

namespace App\Application\SetCredentialClient\Component;

use App\Application\SetCredentialClient\Data\ClientToSet;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\InvalidClient;
use App\Domain\Kind;
use App\Domain\UnknownCredential;
use App\Domain\WrongKind;

/**
 * The connection's client replaced (a rotated secret, another app): checked (1 to 500
 * characters each) and kept, the secret sealed. Its tokens stay until it is connected again. The
 * store can be down: that throws.
 */
final readonly class SaveClient
{
    public function __construct(private Credentials $credentials)
    {
    }

    public function __invoke(ClientToSet $command): Credential|UnknownCredential|WrongKind|InvalidClient
    {
        $credential = $this->credentials->credential($command->id);
        if ($credential === null) {
            return new UnknownCredential($command->id);
        }
        if ($credential->kind !== Kind::OAuth2) {
            return new WrongKind($credential->provider, Kind::OAuth2->value);
        }
        $invalid = ClientCheck::invalid($command->clientId, $command->clientSecret);
        if ($invalid !== null) {
            return $invalid;
        }

        return $this->credentials->setClient($credential->id, trim($command->clientId), trim($command->clientSecret));
    }
}
