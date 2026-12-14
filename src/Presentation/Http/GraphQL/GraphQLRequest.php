<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

/**
 * A GraphQL request, as the gateways send it: the query, its variables and the operation's name
 * (`ReadGraphQLRequest`), and who sends it (the caller its token names; null: no valid token).
 */
final readonly class GraphQLRequest
{
    /** @param array<string, mixed>|null $variables */
    public function __construct(
        public string $query,
        public ?array $variables = null,
        public ?string $operationName = null,
        public ?string $caller = null,
    ) {
    }
}
