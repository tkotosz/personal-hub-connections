<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\CredentialStatus;
use App\Domain\Kind;
use App\Domain\OAuthTokens;
use App\Domain\PendingConnect;
use App\Domain\ProviderDefinition;
use App\Infrastructure\Crypto\Sealer;
use App\Infrastructure\InMemory\InMemoryCredentials;
use App\Infrastructure\InMemory\SettableClock;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresCredentials;
use App\Tests\Application\ConnectionsContext;
use Closure;
use LogicException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

use function Safe\json_encode;

/**
 * A contract test: the same cases for the in-memory store the application tests use and the
 * PostgreSQL one the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it): each case in a schema of its own, dropped after it.
 */
final class CredentialsTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(SettableClock): Credentials}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (SettableClock $clock): Credentials => new InMemoryCredentials($clock)];
        yield 'PostgreSQL' => [static fn (SettableClock $clock): Credentials => self::postgres($clock)];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testAProviderKeepsItsConfirmedDefinition(Closure $adapter): void
    {
        $store = $adapter(new SettableClock());
        $store->confirmDefinition(self::strava());
        $other = ProviderDefinition::from(
            'strava',
            ['token_url' => 'https://elsewhere.example/token'] + ConnectionsContext::strava(),
            false,
        );
        self::assertInstanceOf(ProviderDefinition::class, $other);
        $provider = $store->confirmDefinition($other);

        self::assertSame('https://elsewhere.example/token', $provider->definition?->tokenUrl);
        self::assertSame(['strava'], array_map(static fn ($p) => $p->key, $store->providers()));
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testEachConnectionHasItsOwnClient(Closure $adapter): void
    {
        $clock = new SettableClock();
        $store = $adapter($clock);
        $first = self::add($store, $clock, 'Strava one')->id;
        $clock->move('+1 second');
        $two = self::credential($clock, 'Strava two', 'strava', Kind::OAuth2, 'client-2');
        $second = $store->add($two, 'secret-2')->id;

        self::assertSame('client-1', $store->credential($first)?->clientId);
        self::assertSame('secret-1', $store->clientSecret($first));
        self::assertSame('client-2', $store->credential($second)?->clientId);
        self::assertSame('secret-2', $store->clientSecret($second));

        $replaced = $store->setClient($first, 'client-3', 'secret-3');
        self::assertSame('client-3', $replaced->clientId);
        self::assertSame('secret-3', $store->clientSecret($first));
        self::assertSame('secret-2', $store->clientSecret($second));
        $fields = $store->add(self::credential($clock, 'Garmin key', 'garmin', Kind::Fields), null)->id;
        self::assertNull($store->clientSecret($fields));
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testAConnectionIsConnectedWithItsTokens(Closure $adapter): void
    {
        $clock = new SettableClock();
        $store = $adapter($clock);
        $id = self::add($store, $clock)->id;

        $connected = $store->connect(
            $id,
            self::tokens($clock, '+6 hours'),
            ['read', 'activity:read_all'],
            'Alex',
            $clock->now(),
        );

        self::assertSame(CredentialStatus::Connected, $connected->status);
        self::assertSame(['read', 'activity:read_all'], $connected->grantedScopes);
        self::assertSame('Alex', $connected->account);
        self::assertSame('access-1', $store->tokens($id)?->accessToken);
        self::assertSame('refresh-1', $store->tokens($id)->refreshToken);
        self::assertSame(
            $clock->now()->modify('+6 hours')->format('Y-m-d\TH:i:s'),
            $store->tokens($id)->expiresAt?->format('Y-m-d\TH:i:s'),
        );
        self::assertSame([$id], array_map(static fn (Credential $c) => $c->id, $store->all()));
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testAWaitingConnectIsTakenOnceAndNotAfterItExpires(Closure $adapter): void
    {
        $clock = new SettableClock();
        $store = $adapter($clock);
        $id = self::add($store, $clock)->id;
        $store->rememberConnect(new PendingConnect('hash-1', $id, 'verifier-1', $clock->now()->modify('+10 minutes')));
        $store->rememberConnect(new PendingConnect('hash-2', $id, null, $clock->now()->modify('+10 minutes')));

        $taken = $store->takeConnect('hash-1', $clock->now());
        self::assertSame($id, $taken?->credentialId);
        self::assertSame('verifier-1', $taken->codeVerifier);
        self::assertNull($store->takeConnect('hash-1', $clock->now()));
        self::assertNull($store->takeConnect('hash-2', $clock->now()->modify('+11 minutes')));
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testARefreshRunsOnlyForTokensThatStillExpire(Closure $adapter): void
    {
        $clock = new SettableClock();
        $store = $adapter($clock);
        $id = self::add($store, $clock)->id;
        $store->connect($id, self::tokens($clock, '+1 hour'), [], null, $clock->now());
        $calls = new class {
            public int $count = 0;
        };
        $refresh = static function (OAuthTokens $old) use ($calls, $clock): OAuthTokens {
            ++$calls->count;

            return new OAuthTokens('access-2', $clock->now()->modify('+6 hours'), $old->refreshToken);
        };

        $kept = $store->refresh($id, $clock->now()->modify('+5 minutes'), $refresh);
        self::assertSame('access-1', $kept instanceof OAuthTokens ? $kept->accessToken : null);
        self::assertSame(0, $calls->count);

        $new = $store->refresh($id, $clock->now()->modify('+2 hours'), $refresh);
        self::assertSame('access-2', $new instanceof OAuthTokens ? $new->accessToken : null);
        self::assertSame(1, $calls->count);
        self::assertSame('access-2', $store->tokens($id)?->accessToken);
        self::assertSame('refresh-1', $store->tokens($id)->refreshToken);
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testGrantsReplaceTheServicesOtherConnectionAndGoWithTheConnection(Closure $adapter): void
    {
        $clock = new SettableClock();
        $store = $adapter($clock);
        $write = self::add($store, $clock, 'Strava write')->id;
        $clock->move('+1 second');
        $read = self::add($store, $clock, 'Strava read')->id;

        $store->grant($write, 'wornways');
        $store->grant($write, 'activities');
        $store->grant($read, 'wornways');

        self::assertSame($read, $store->grantedTo('wornways', 'strava')?->id);
        self::assertSame(['activities'], $store->credential($write)?->grants);
        self::assertSame(['wornways'], $store->credential($read)?->grants);
        $store->revoke($read, 'wornways');
        self::assertNull($store->grantedTo('wornways', 'strava'));

        $store->delete($write);
        self::assertNull($store->credential($write));
        self::assertNull($store->grantedTo('activities', 'strava'));
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testFieldValuesAreKeptAndForgottenOnDisconnect(Closure $adapter): void
    {
        $clock = new SettableClock();
        $store = $adapter($clock);
        $id = $store->add(self::credential($clock, 'Garmin key', 'garmin', Kind::Fields), null)->id;

        $set = $store->setFields(
            $id,
            ['key' => 'abc'],
            ['user' => 'alex'],
            new DateTimeImmutable('2027-12-10T00:00:00Z'),
            $clock->now(),
        );
        self::assertSame(['key' => 'abc'], $store->secretFields($id));
        self::assertSame(['user' => 'alex'], $set->plainFields);
        self::assertSame(['key'], $set->secretFieldsSet);
        self::assertSame('2027-12-10', $set->expiresAt?->format('Y-m-d'));

        $gone = $store->disconnect($id);
        self::assertSame(CredentialStatus::NotConnected, $gone->status);
        self::assertSame([], $store->secretFields($id));
        self::assertNull($gone->expiresAt);
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testFailingIsMarkedOnceAndUseIsKept(Closure $adapter): void
    {
        $clock = new SettableClock();
        $store = $adapter($clock);
        $id = self::add($store, $clock)->id;
        $store->connect($id, self::tokens($clock, '+1 hour'), [], null, $clock->now());

        $store->used($id, $clock->now());
        $failed = $store->fail($id, 'invalid_grant (400)', $clock->now());
        $store->fail($id, 'invalid_grant (400)', $clock->now());

        self::assertSame(CredentialStatus::Failing, $failed->status);
        self::assertSame('invalid_grant (400)', $failed->lastError);
        self::assertSame($clock->now()->format('Y-m-d\TH:i:s'), $failed->lastUsedAt?->format('Y-m-d\TH:i:s'));
        self::assertNull(
            $store->refresh(
                $id,
                $clock->now()->modify('+2 hours'),
                static fn () => throw new LogicException('no refresh'),
            ),
        );
    }

    /** @param Closure(SettableClock): Credentials $adapter */
    #[DataProvider('adapters')]
    public function testRemindersAreDueOnceAtEachStep(Closure $adapter): void
    {
        $clock = new SettableClock('2026-12-14T10:00:00Z');
        $store = $adapter($clock);
        $id = $store->add(self::credential($clock, 'Garmin key', 'garmin', Kind::Fields), null)->id;
        $store->setFields($id, ['key' => 'abc'], [], new DateTimeImmutable('2026-12-24T00:00:00Z'), $clock->now());

        $due = $store->dueReminders($clock->now());
        self::assertSame([[$id, 14]], array_map(static fn ($r) => [$r->credentialId, $r->days], $due));
        $store->remind($due[0]);
        self::assertSame([], $store->dueReminders($clock->now()));

        $clock->move('+8 days');
        $due = $store->dueReminders($clock->now());
        self::assertSame([[$id, 2]], array_map(static fn ($r) => [$r->credentialId, $r->days], $due));
        $store->remind($due[0]);
        self::assertSame([], $store->dueReminders($clock->now()));
    }

    public function testARefreshHoldsTheConnectionsRowSoNoSecondRefreshRuns(): void
    {
        $clock = new SettableClock();
        $store = self::postgres($clock);
        $id = self::add($store, $clock)->id;
        $store->connect($id, self::tokens($clock, '+1 minute'), [], null, $clock->now());
        $url = getenv('TEST_DATABASE_URL');
        self::assertIsString($url);
        $other = Connection::fromUrl($url);
        $other->exec('SET search_path TO contract_test');

        $locked = null;
        $refresh = static function (OAuthTokens $old) use ($other, $id, &$locked): OAuthTokens {
            try {
                $other->prepare('SELECT id FROM credentials WHERE id = ? FOR UPDATE NOWAIT')->execute([$id]);
                $locked = false;
            } catch (PDOException) {
                $locked = true;
            }

            return new OAuthTokens('access-2', null, $old->refreshToken);
        };
        $store->refresh($id, $clock->now()->modify('+5 minutes'), $refresh);

        self::assertTrue($locked, 'another connection cannot lock the row while a refresh runs');
        $other->prepare('SELECT id FROM credentials WHERE id = ? FOR UPDATE NOWAIT')->execute([$id]);
    }

    public function testThePostgresStoreKeepsNoSecretInTheClear(): void
    {
        $clock = new SettableClock();
        $store = self::postgres($clock);
        $id = $store->add(self::credential($clock, 'Strava read', 'strava', Kind::OAuth2), 'client-secret-value')->id;
        $store->connect($id, self::tokens($clock, '+1 hour'), [], null, $clock->now());
        $fields = $store->add(self::credential($clock, 'Garmin key', 'garmin', Kind::Fields), null)->id;
        $store->setFields($fields, ['key' => 'field-secret-value'], [], null, $clock->now());

        $dump = '';
        foreach (['providers', 'credentials', 'outbox'] as $table) {
            $rows = self::$pdo?->query("SELECT * FROM $table");
            $dump .= json_encode($rows === false || $rows === null ? [] : $rows->fetchAll());
        }
        foreach (['client-secret-value', 'access-1', 'refresh-1', 'field-secret-value'] as $secret) {
            self::assertStringNotContainsString($secret, $dump);
        }
    }

    private static function add(Credentials $store, SettableClock $clock, string $name = 'Strava read'): Credential
    {
        return $store->add(self::credential($clock, $name, 'strava', Kind::OAuth2), 'secret-1');
    }

    private static function credential(
        SettableClock $clock,
        string $name,
        string $provider,
        Kind $kind,
        string $clientId = 'client-1',
    ): Credential {
        return new Credential(
            '',
            $provider,
            $name,
            $kind,
            $kind === Kind::OAuth2 ? ['activity:read_all'] : [],
            [],
            null,
            CredentialStatus::NotConnected,
            null,
            [],
            [],
            $clock->now(),
            clientId: $kind === Kind::OAuth2 ? $clientId : null,
        );
    }

    private static function tokens(SettableClock $clock, string $lifetime): OAuthTokens
    {
        return new OAuthTokens('access-1', $clock->now()->modify($lifetime), 'refresh-1');
    }

    private static function strava(): ProviderDefinition
    {
        $definition = ProviderDefinition::from('strava', ConnectionsContext::strava(), false);
        if (!$definition instanceof ProviderDefinition) {
            throw new LogicException($definition->reason);
        }

        return $definition;
    }

    private static function postgres(SettableClock $clock): PostgresCredentials
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresCredentials(
            self::$pdo,
            new EventRecorder(new PdoOutbox(self::$pdo), 'connections', clock: $clock),
            new Sealer(base64_encode(random_bytes(32))),
            $clock,
            false,
        );
    }
}
