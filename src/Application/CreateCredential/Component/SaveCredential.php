<?php

declare(strict_types=1);

namespace App\Application\CreateCredential\Component;

use App\Application\Common\Definitions;
use App\Application\CreateCredential\Data\NewCredential;
use App\Application\SetCredentialClient\Component\ClientCheck;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\CredentialStatus;
use App\Domain\InvalidClient;
use App\Domain\InvalidDefinition;
use App\Domain\InvalidName;
use App\Domain\InvalidScopes;
use App\Domain\Kind;
use App\Domain\ProviderDefinition;
use App\Domain\Scopes;
use App\Domain\UnknownProvider;
use Psr\Clock\ClockInterface;

/**
 * The connection kept, not connected yet. Its kind comes from the provider's definition; the
 * first connection of a provider confirms the definition the files offer (the addresses its
 * client secret and tokens go to are the ones the owner saw). oauth2: its own client (id and
 * secret, 1 to 500 characters each) and scopes. The store can be down: that throws.
 */
final readonly class SaveCredential
{
    public function __construct(
        private Definitions $definitions,
        private Credentials $credentials,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        NewCredential $command,
    ): Credential|InvalidName|InvalidScopes|InvalidClient|UnknownProvider|InvalidDefinition {
        $name = trim($command->name);
        if ($name === '' || mb_strlen($name) > 80) {
            return new InvalidName($command->name);
        }
        $definition = $this->definitions->known($command->provider);
        if (!$definition instanceof ProviderDefinition) {
            return $definition;
        }
        $scopes = $definition->kind === Kind::OAuth2 ? Scopes::from($command->scopes) : [];
        if ($scopes instanceof InvalidScopes) {
            return $scopes;
        }
        $oauth2 = $definition->kind === Kind::OAuth2;
        $invalid = $oauth2 ? ClientCheck::invalid($command->clientId, $command->clientSecret) : null;
        if ($invalid !== null) {
            return $invalid;
        }
        if ($this->credentials->provider($command->provider)?->definition === null) {
            $this->credentials->confirmDefinition($definition);
        }

        return $this->credentials->add(new Credential(
            '',
            $command->provider,
            $name,
            $definition->kind,
            $scopes,
            [],
            null,
            CredentialStatus::NotConnected,
            null,
            [],
            [],
            $this->clock->now(),
            clientId: $oauth2 ? trim($command->clientId) : null,
        ), $oauth2 ? trim($command->clientSecret) : null);
    }
}
