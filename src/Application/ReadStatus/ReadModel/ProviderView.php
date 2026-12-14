<?php

declare(strict_types=1);

namespace App\Application\ReadStatus\ReadModel;

use App\Domain\ProviderDefinition;
use DateTimeImmutable;

/**
 * A provider as the owner sees it: the definition in use (`definition`: the confirmed one, else
 * the one offered), the one offered now when it differs or is no use, who defines it, its client
 * (the id; the secret never), what services need of it.
 */
final readonly class ProviderView
{
    /**
     * @param list<string> $definedBy
     * @param list<NeedView> $needs
     */
    public function __construct(
        public string $key,
        public ProviderState $state,
        public ?ProviderDefinition $definition,
        public ?ProviderDefinition $offered,
        public ?string $problem,
        public array $definedBy,
        public ?string $clientId,
        public ?DateTimeImmutable $clientSetAt,
        public array $needs,
    ) {
    }
}
