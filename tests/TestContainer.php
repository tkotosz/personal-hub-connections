<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\CallbackAddress;
use App\Domain\Catalog;
use App\Domain\Credentials;
use App\Domain\OAuthClient;
use App\Domain\RandomTokens;
use App\Infrastructure\InMemory\FixedRandomTokens;
use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Infrastructure\InMemory\InMemoryCredentials;
use App\Infrastructure\InMemory\InMemoryOAuthClient;
use App\Infrastructure\InMemory\SettableClock;
use App\Presentation\Http\Callers;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the
 * in-memory adapters in place of PostgreSQL, the collected catalog and the providers, a clock
 * the tests set, predictable random tokens, and an SQLite database in memory with the tables the
 * health and metrics endpoints read: what the application tests (Behat calls `create()` for each
 * scenario, behat.php), the port tests and the end-to-end tests run on. No broker.
 */
final class TestContainer
{
    /** the token secret of the tests' callers (`tokenFor()`) */
    public const string SECRET = 'test-secret';

    public const string CALLBACK = 'https://admin.example.test/connections/callback';

    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $clock = new SettableClock();
        $credentials = new InMemoryCredentials($clock);
        $catalog = new InMemoryCatalog();
        $oauth = new InMemoryOAuthClient($clock);

        return Kernel::boot(dirname(__DIR__), [
            SettableClock::class => $clock,
            ClockInterface::class => $clock,
            InMemoryCredentials::class => $credentials,
            Credentials::class => $credentials,
            InMemoryCatalog::class => $catalog,
            Catalog::class => $catalog,
            InMemoryOAuthClient::class => $oauth,
            OAuthClient::class => $oauth,
            RandomTokens::class => new FixedRandomTokens(),
            CallbackAddress::class => new CallbackAddress(self::CALLBACK),
            Callers::class => new Callers(self::SECRET),
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** A caller's token, as personal-hub's bin/service-token makes it, with the tests' secret. */
    public static function tokenFor(string $caller): string
    {
        return $caller . '.' . rtrim(
            strtr(base64_encode(hash_hmac('sha256', "personal-hub:$caller", self::SECRET, true)), '+/', '-_'),
            '=',
        );
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE credentials (id TEXT PRIMARY KEY, status TEXT)');
        $pdo->exec('CREATE TABLE grants (service TEXT, provider TEXT, credential_id TEXT)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');

        return $pdo;
    }
}
