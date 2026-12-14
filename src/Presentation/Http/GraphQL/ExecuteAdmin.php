<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Presentation\Http\Callers;
use GraphQL\Error\SyntaxError;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\Parser;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;

/**
 * The request executed on the admin subgraph, its result (data and errors) answered as JSON with
 * 200 — for the owner only (the gateways send `OWNER_TOKEN`). Anyone else may read the schema
 * (`{ _service { sdl } }`, which bin/compose-schema and contract-verify read without a token);
 * any other request is 401 (no valid token) or 403 (a service's token).
 */
final readonly class ExecuteAdmin
{
    public function __construct(private AdminSubgraph $admin, private Respond $respond)
    {
    }

    public function __invoke(GraphQLRequest $request): ResponseInterface
    {
        if ($request->caller !== Callers::OWNER && !self::onlyTheSchema($request->query)) {
            return $this->respond->json(
                $request->caller === null ? 401 : 403,
                ['errors' => [['message' => 'Only the owner reads and changes connections.']]],
            );
        }

        return $this->respond->json(
            200,
            $this->admin->subgraph()->execute($request->query, $request->variables, $request->operationName),
        );
    }

    /** Whether every operation in the query asks only for `_service` (and `__typename`). */
    private static function onlyTheSchema(string $query): bool
    {
        try {
            $document = Parser::parse($query);
        } catch (SyntaxError) {
            return false;
        }
        $operations = 0;
        foreach ($document->definitions as $definition) {
            if (!$definition instanceof OperationDefinitionNode || $definition->operation !== 'query') {
                return false;
            }
            ++$operations;
            foreach ($definition->selectionSet->selections as $selection) {
                if (
                    !$selection instanceof FieldNode
                    || !in_array($selection->name->value, ['_service', '__typename'], true)
                ) {
                    return false;
                }
            }
        }

        return $operations > 0;
    }
}
