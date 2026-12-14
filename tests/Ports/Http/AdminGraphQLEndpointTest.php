<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CreateCredential\CreateCredential;
use App\Application\CreateCredential\Data\NewCredential;
use App\Application\GrantCredential\GrantCredential;
use App\Domain\InvalidName;
use App\Domain\MissingScopes;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Tkotosz\Container\Container;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

use function Safe\json_encode;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases: only the
 * owner gets in (the schema is open), the arguments are the command, errors are user errors.
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testTheArgumentsAreTheCommand(): void
    {
        $create = StandIn::giving(new InvalidName(''));

        $answer = self::send(self::owner(self::query(
            'mutation { createCredential(input: {provider: "strava", name: "Strava read", scopes: ["read"]}) '
            . '{ credential { id } userErrors { path code message } } }',
        )), [CreateCredential::class => $create]);

        self::assertEquals(new NewCredential('strava', 'Strava read', ['read']), $create->received());
        self::assertSame(['data' => ['createCredential' => [
            'credential' => null,
            'userErrors' => [
                ['path' => ['input', 'name'], 'code' => 'INVALID_NAME', 'message' => 'A name is 1 to 80 characters.'],
            ],
        ]]], Responses::json($answer));
    }

    public function testAMissingScopeIsAUserError(): void
    {
        $answer = self::send(self::owner(self::query(
            'mutation { grantCredential(input: {id: "01a2", service: "activities"}) { userErrors { code message } } }',
        )), [GrantCredential::class => StandIn::giving(new MissingScopes('activities', ['activity:write']))]);

        self::assertSame(['data' => ['grantCredential' => ['userErrors' => [[
            'code' => 'MISSING_SCOPES',
            'message' => 'activities needs scopes the connection lacks: activity:write.',
        ]]]]], Responses::json($answer));
    }

    public function testOnlyTheOwnerGetsIn(): void
    {
        $query = self::query('{ connectionsStatus { problems } }');

        self::assertSame(401, Responses::status(self::send($query, [])));
        self::assertSame(
            403,
            Responses::status(self::send(Requests::withToken($query, TestContainer::tokenFor('activities')), [])),
        );
        self::assertSame(200, Responses::status(self::send(self::owner($query), [])));
    }

    public function testAnyoneReadsTheSchema(): void
    {
        $answer = self::send(self::query('{ _service { sdl } }'), []);

        self::assertSame(200, Responses::status($answer));
        self::assertStringContainsString('type ConnectionsStatus', json_encode(Responses::json($answer)));
    }

    private static function owner(ServerRequestInterface $request): ServerRequestInterface
    {
        return Requests::withToken($request, TestContainer::tokenFor('owner'));
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
