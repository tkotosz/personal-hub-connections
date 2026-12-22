<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Infrastructure\InMemory\InMemoryOAuthClient;
use App\Tests\Application\ConnectionsContext;
use App\Tests\TestContainer;
use PDO;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

use function Safe\json_encode;

/**
 * End to end, through the booted kernel with the in-memory adapters: the owner connects Strava
 * and grants it over GraphQL, the service gets its token over HTTP; and the contract's
 * operations endpoints answer.
 */
final class ApplicationTest extends TestCase
{
    public function testTheOwnerConnectsAndTheServiceGetsItsToken(): void
    {
        $kernel = TestContainer::kernel();
        $catalog = $kernel->container()->get(InMemoryCatalog::class);
        $catalog->offer('activities', 'strava', ConnectionsContext::strava());
        $catalog->need('activities', 'strava', ['activity:read_all']);
        $kernel->container()->get(InMemoryOAuthClient::class)->codes[] = 'code-ok';

        $created = self::graphql(
            $kernel,
            'mutation { createCredential(input: {provider: "strava", name: "Strava read", '
            . 'scopes: ["activity:read_all"], clientId: "c1", clientSecret: "s1"}) { credential { id clientId } } }',
        );
        self::assertSame('c1', self::text($created, 'createCredential', 'credential', 'clientId'));
        $id = self::text($created, 'createCredential', 'credential', 'id');
        $address = self::text(
            self::graphql($kernel, "mutation { connectCredential(id: \"$id\") { authorizeUrl } }"),
            'connectCredential',
            'authorizeUrl',
        );
        $state = ConnectionsContext::state($address);
        $done = self::graphql(
            $kernel,
            "mutation { completeCredentialConnect(input: {state: \"$state\", code: \"code-ok\"}) "
            . '{ credential { status account } userErrors { code } } }',
        );
        self::assertSame(
            ['status' => 'CONNECTED', 'account' => 'Alex'],
            self::at($done, 'completeCredentialConnect', 'credential'),
        );
        self::graphql(
            $kernel,
            "mutation { grantCredential(input: {id: \"$id\", service: \"activities\"}) { userErrors { code } } }",
        );

        $answer = $kernel->handle(
            Requests::withToken(Requests::get('/connections/strava/credential'), TestContainer::tokenFor('activities')),
        );
        self::assertSame(200, $answer->getStatusCode());
        self::assertSame('access-1', self::at(Responses::json($answer), 'accessToken'));

        $status = self::graphql(
            $kernel,
            '{ connectionsStatus { providers { key state needs { service credentialId } } credentials { name '
            . 'status grants { service } } } }',
        );
        self::assertSame(
            [['key' => 'strava', 'state' => 'READY', 'needs' => [['service' => 'activities', 'credentialId' => $id]]]],
            self::at($status, 'connectionsStatus', 'providers'),
        );
        self::assertStringNotContainsString('access-1', json_encode($status));
        self::assertStringNotContainsString('s1', json_encode($status));
    }

    public function testAKeyWithItsExpiryIsEnteredAndHandedOut(): void
    {
        $kernel = TestContainer::kernel();
        $catalog = $kernel->container()->get(InMemoryCatalog::class);
        $catalog->offer('activities', 'garmin', [
            'name' => 'Garmin Personal API key',
            'kind' => 'fields',
            'fields' => [['name' => 'key', 'label' => 'Key', 'secret' => true]],
            'expires' => true,
        ]);
        $catalog->need('activities', 'garmin');

        $created = self::graphql(
            $kernel,
            'mutation { createCredential(input: {provider: "garmin", name: "Garmin key"}) { credential { id } } }',
        );
        $id = self::text($created, 'createCredential', 'credential', 'id');
        $set = self::graphql(
            $kernel,
            "mutation { setCredentialFields(input: {id: \"$id\", values: [{name: \"key\", value: \"k3y\"}], "
            . 'expiresAt: "2027-12-10T00:00:00.000Z"}) '
            . '{ credential { status expiresAt fields { name value secret set } } '
            . 'userErrors { code message } } }',
        );
        self::assertSame([
            'status' => 'CONNECTED',
            'expiresAt' => '2027-12-10T00:00:00.000Z',
            'fields' => [['name' => 'key', 'value' => null, 'secret' => true, 'set' => true]],
        ], self::at($set, 'setCredentialFields', 'credential'));
        self::graphql(
            $kernel,
            "mutation { grantCredential(input: {id: \"$id\", service: \"activities\"}) { userErrors { code } } }",
        );

        $answer = $kernel->handle(
            Requests::withToken(Requests::get('/connections/garmin/credential'), TestContainer::tokenFor('activities')),
        );
        self::assertSame(
            ['kind' => 'fields', 'fields' => ['key' => 'k3y'], 'expiresAt' => '2027-12-10T00:00:00.000Z'],
            Responses::json($answer),
        );
    }

    public function testTheOperationsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        self::assertSame(200, $kernel->handle(Requests::get('/health'))->getStatusCode());
        $metrics = (string) $kernel->handle(Requests::get('/metrics'))->getBody();
        self::assertStringContainsString('connections_outbox_pending 0', $metrics);
        self::assertStringContainsString('connections_credentials{status="failing"} 0', $metrics);
        self::assertStringContainsString(
            'connections_status',
            (string) $kernel->handle(Requests::get('/mcp-tools/admin.graphql'))->getBody(),
        );
        self::assertSame(404, $kernel->handle(Requests::get('/nothing'))->getStatusCode());
    }

    public function testTheMetricsNameTheServicesWhoseConnectionFails(): void
    {
        $kernel = TestContainer::kernel();
        $pdo = $kernel->container()->get(PDO::class);
        $pdo->exec("INSERT INTO credentials (id, status) VALUES ('c1', 'failing'), ('c2', 'connected')");
        $pdo->exec("INSERT INTO grants (service, provider, credential_id) VALUES ('mail', 'gmail', 'c1'),"
            . " ('notifier', 'gmail', 'c1'), ('activities', 'garmin', 'c2')");

        $metrics = (string) $kernel->handle(Requests::get('/metrics'))->getBody();

        self::assertStringContainsString(
            "connections_grant_failing{service=\"activities\",provider=\"garmin\"} 0\n"
            . "connections_grant_failing{service=\"mail\",provider=\"gmail\"} 1\n"
            . "connections_grant_failing{service=\"notifier\",provider=\"gmail\"} 1\n",
            $metrics,
        );
    }

    /** The answer's data. */
    private static function graphql(Kernel $kernel, string $query): mixed
    {
        $request = Requests::withToken(
            Requests::json('/graphql/admin', ['query' => $query]),
            TestContainer::tokenFor('owner'),
        );
        $answer = Responses::json($kernel->handle($request));
        self::assertIsArray($answer);
        self::assertArrayNotHasKey('errors', $answer, json_encode($answer));

        return $answer['data'] ?? null;
    }

    /** The value at the path of keys. */
    private static function at(mixed $value, string ...$path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($value);
            $value = $value[$key] ?? null;
        }

        return $value;
    }

    private static function text(mixed $value, string ...$path): string
    {
        $text = self::at($value, ...$path);
        self::assertIsString($text);

        return $text;
    }
}
