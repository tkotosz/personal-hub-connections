<?php

declare(strict_types=1);

use App\Domain\CallbackAddress;
use App\Domain\Catalog;
use App\Domain\Credentials;
use App\Domain\OAuthClient;
use App\Domain\RandomTokens;
use App\Infrastructure\Catalog\FileCatalog;
use App\Infrastructure\Crypto\Sealer;
use App\Infrastructure\Crypto\SecureRandomTokens;
use App\Infrastructure\Events\CorrelationIdExtension;
use App\Infrastructure\OAuth\HttpOAuthClient;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresCredentials;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Callers;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Actor\Actor;
use PersonalHub\Sdk\Actor\ActorExtension;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\CloudEventsOutbox\TraceContext;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables: personal-hub's bin/platform-services writes them into
// var/platform-services/connections.env, which its compose.yaml passes on.

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (personal-hub's bin/platform-services writes it)");
// http:// provider addresses allowed: only for local stand-ins (personal-hub's e2e check)
$allowHttp = static fn (Container $c): bool
    => $c->get(Environment::class)->variable('CONNECTIONS_ALLOW_HTTP') === 'true';

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker: the outbox)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // providers, connections and grants, kept in PostgreSQL with every secret sealed
    Credentials::class => static fn (Container $c): Credentials => new PostgresCredentials(
        $c->get(PDO::class),
        $c->get(EventRecorder::class),
        $c->get(Sealer::class),
        $c->get(ClockInterface::class),
        $allowHttp($c),
    ),
    Sealer::class => static fn (Container $c): Sealer => new Sealer($required($c, 'CONNECTIONS_ENCRYPTION_KEY')),
    ClockInterface::class => SystemClock::class,
    RandomTokens::class => SecureRandomTokens::class,

    // what the services' connections.yaml files say, as personal-hub collected them
    Catalog::class => static fn (Container $c): Catalog => new FileCatalog(
        $c->get(Environment::class)->variable('CONNECTIONS_CATALOG') ?? '/catalog/catalog.json',
        $allowHttp($c),
    ),

    // the providers' token addresses: an HTTP client with no logger, so no request to a provider
    // and no answer (they carry the secrets) is ever logged
    OAuthClient::class => static fn (Container $c): OAuthClient => new HttpOAuthClient(
        HttpClient::create(),
        $c->get(ClockInterface::class),
    ),
    // where providers send the browser back: the admin app's callback page
    CallbackAddress::class => static fn (Container $c): CallbackAddress => new CallbackAddress(
        $required($c, 'CONNECTIONS_CALLBACK_URL'),
    ),
    // who calls: the owner (the gateways' token) or a service (its SERVICE_TOKEN)
    Callers::class => static fn (Container $c): Callers => new Callers($required($c, 'SERVICE_TOKEN_SECRET')),

    // events: recorded in the outbox table in the change's transaction, with the trace and the
    // request's correlation id
    EventRecorder::class => static fn (Container $c): EventRecorder => new EventRecorder(
        new PdoOutbox($c->get(PDO::class)),
        'connections',
        [new TraceContext(), $c->get(CorrelationIdExtension::class), $c->get(ActorExtension::class)],
    ),
    // who does what is being done (personal-hub contract/events.md): the request's client, or
    // `system` outside a request
    Actor::class => static fn (): Actor => new Actor(),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'connections',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'connections'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume in personal-hub's compose.yaml). The tests keep none
    // (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (OTEL_* in personal-hub's compose.yaml):
    // a run's span is a child of the span current when it starts (the request's, an event's
    // consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
