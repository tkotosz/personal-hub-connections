<?php

declare(strict_types=1);

namespace App\Application\SetProviderClient\Component;

use App\Application\Common\Definitions;
use App\Application\SetProviderClient\Data\NewClient;
use App\Domain\Credentials;
use App\Domain\InvalidClient;
use App\Domain\InvalidDefinition;
use App\Domain\Kind;
use App\Domain\Provider;
use App\Domain\ProviderDefinition;
use App\Domain\UnknownProvider;
use App\Domain\WrongKind;
use Psr\Clock\ClockInterface;

/**
 * The client kept, with the definition the files offer now: entering the client is the owner
 * confirming that definition (the addresses the secret goes to). The store can be down: that throws.
 */
final readonly class SaveClient
{
    public function __construct(
        private Definitions $definitions,
        private Credentials $credentials,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(NewClient $client): Provider|InvalidClient|UnknownProvider|InvalidDefinition|WrongKind
    {
        foreach (['clientId' => $client->clientId, 'clientSecret' => $client->clientSecret] as $field => $value) {
            if (trim($value) === '' || strlen($value) > 500) {
                return new InvalidClient($field);
            }
        }
        $definition = $this->definitions->offered($client->provider);
        if (!$definition instanceof ProviderDefinition) {
            return $definition;
        }
        if ($definition->kind !== Kind::OAuth2) {
            return new WrongKind($client->provider, Kind::OAuth2->value);
        }

        return $this->credentials->setClient(
            $definition,
            trim($client->clientId),
            trim($client->clientSecret),
            $this->clock->now(),
        );
    }
}
