<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `connections_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the connections by status, and
 * for each grant whether its connection fails (the platform's alert names the service by it).
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP connections_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE connections_outbox_pending gauge',
            'connections_outbox_pending ' . $this->count('outbox'),
            '# HELP connections_credentials Connections, by status (failing: its provider refused it, the owner '
            . 'reconnects).',
            '# TYPE connections_credentials gauge',
            ...array_map(
                fn (string $status): string => "connections_credentials{status=\"$status\"} "
                    . $this->byStatus($status),
                ['not_connected', 'connected', 'failing'],
            ),
            '# HELP connections_grant_failing Whether the connection a service was granted at a provider is failing '
            . '(1: the owner reconnects it).',
            '# TYPE connections_grant_failing gauge',
            ...$this->grants(),
        ]) . "\n";
    }

    /** @return list<string> a line for each grant; service and provider names hold no character to escape */
    private function grants(): array
    {
        $grants = $this->pdo->query(
            'SELECT grants.service, grants.provider,'
            . " CASE WHEN credentials.status = 'failing' THEN 1 ELSE 0 END AS failing"
            . ' FROM grants JOIN credentials ON credentials.id = grants.credential_id'
            . ' ORDER BY grants.service, grants.provider',
        );
        $lines = [];
        foreach ($grants === false ? [] : $grants->fetchAll(PDO::FETCH_NUM) as $row) {
            [$service, $provider, $failing] = is_array($row) ? $row : [null, null, null];
            if (is_string($service) && is_string($provider) && is_numeric($failing)) {
                $lines[] = "connections_grant_failing{service=\"$service\",provider=\"$provider\"} " . (int) $failing;
            }
        }

        return $lines;
    }

    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }

    private function byStatus(string $status): int
    {
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM credentials WHERE status = ?');
        $count->execute([$status]);

        return (int) $count->fetchColumn();
    }
}
