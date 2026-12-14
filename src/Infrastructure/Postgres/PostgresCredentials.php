<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\CredentialStatus;
use App\Domain\Kind;
use App\Domain\OAuthTokens;
use App\Domain\PendingConnect;
use App\Domain\Provider;
use App\Domain\ProviderDefinition;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\Reminder;
use App\Infrastructure\Crypto\Sealer;
use App\Infrastructure\Notices;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\json_decode;
use function Safe\preg_match;

/**
 * Providers, connections, grants and waiting connects in the service's PostgreSQL database
 * (`migrations/001-connections.sql`), every secret sealed. A change and its events (into the
 * outbox table, through the same connection) are saved in one transaction. A refresh locks the
 * connection's row (`SELECT … FOR UPDATE`), so one refresh runs at a time.
 */
final readonly class PostgresCredentials implements Credentials
{
    private const string TIME = 'Y-m-d H:i:s.uP';
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';
    private const string COLUMNS = 'c.id, c.provider, c.name, c.kind, c.scopes, c.granted_scopes, c.account, c.status, '
        . 'c.plain_fields, c.secret_fields_set, c.last_error';

    public function __construct(
        private PDO $pdo,
        private EventRecorder $events,
        private Sealer $sealer,
        private ClockInterface $clock,
        private bool $allowHttp,
    ) {
    }

    public function provider(string $key): ?Provider
    {
        $rows = $this->rows(
            'SELECT key, definition, client_id, ' . self::time('client_set_at') . ' FROM providers WHERE key = ?',
            [$key],
        );

        return $rows === [] ? null : $this->toProvider($rows[0]);
    }

    public function providers(): array
    {
        return array_map(
            $this->toProvider(...),
            $this->rows(
                'SELECT key, definition, client_id, ' . self::time('client_set_at') . ' FROM providers ORDER BY key',
            ),
        );
    }

    public function setClient(
        ProviderDefinition $definition,
        string $clientId,
        string $clientSecret,
        DateTimeImmutable $at,
    ): Provider {
        $this->run(fn () => $this->execute(
            'INSERT INTO providers (key, definition, client_id, client_secret_sealed, client_set_at) VALUES (?, '
            . '?, ?, ?, ?) '
            . 'ON CONFLICT (key) DO UPDATE SET definition = excluded.definition, client_id = excluded.client_id, '
            . 'client_secret_sealed = excluded.client_secret_sealed, client_set_at = excluded.client_set_at',
            [
                $definition->key,
                self::json($definition->normalized()),
                $clientId,
                $this->sealer->seal($clientSecret),
                $at->format(self::TIME),
            ],
        ));

        return $this->provider($definition->key) ?? throw new RuntimeException('The provider was not kept');
    }

    public function confirmDefinition(ProviderDefinition $definition): Provider
    {
        $this->run(fn () => $this->execute(
            'INSERT INTO providers (key, definition) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET definition = '
            . 'excluded.definition',
            [$definition->key, self::json($definition->normalized())],
        ));

        return $this->provider($definition->key) ?? throw new RuntimeException('The provider was not kept');
    }

    public function clientSecret(string $provider): ?string
    {
        $rows = $this->rows('SELECT client_secret_sealed FROM providers WHERE key = ?', [$provider]);
        $sealed = $rows[0]['client_secret_sealed'] ?? null;

        return is_string($sealed) ? $this->sealer->open($sealed) : null;
    }

    public function add(Credential $credential): Credential
    {
        $id = Uuid7::at($credential->createdAt);
        $this->run(fn () => $this->execute(
            'INSERT INTO credentials (id, provider, name, kind, scopes, status, created_at) VALUES (?, ?, ?, ?, '
            . '?, ?, ?)',
            [
                $id,
                $credential->provider,
                $credential->name,
                $credential->kind->value,
                self::json($credential->scopes),
                CredentialStatus::NotConnected->value,
                $credential->createdAt->format(self::TIME),
            ],
        ));

        return $this->mustFind($id);
    }

    public function credential(string $id): ?Credential
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
            return null;
        }
        $found = $this->find('WHERE c.id = ?', [$id]);

        return $found[0] ?? null;
    }

    public function all(): array
    {
        return $this->find('', []);
    }

    public function rememberConnect(PendingConnect $pending): void
    {
        $this->run(function () use ($pending): void {
            $this->execute(
                'DELETE FROM pending_connects WHERE expires_at < ?',
                [$this->clock->now()->format(self::TIME)],
            );
            $this->execute(
                'INSERT INTO pending_connects (state_hash, credential_id, code_verifier_sealed, expires_at) '
                . 'VALUES (?, ?, ?, ?)',
                [
                    $pending->stateHash,
                    $pending->credentialId,
                    $pending->codeVerifier === null ? null : $this->sealer->seal($pending->codeVerifier),
                    $pending->expiresAt->format(self::TIME),
                ],
            );
        });
    }

    public function takeConnect(string $stateHash, DateTimeImmutable $now): ?PendingConnect
    {
        $row = $this->run(fn (): ?array => $this->rows(
            'DELETE FROM pending_connects WHERE state_hash = ? AND expires_at > ? '
            . 'RETURNING credential_id, code_verifier_sealed, ' . self::time('expires_at'),
            [$stateHash, $now->format(self::TIME)],
        )[0] ?? null);
        if ($row === null) {
            return null;
        }
        $verifier = $row['code_verifier_sealed'] ?? null;

        return new PendingConnect(
            $stateHash,
            self::string($row['credential_id'] ?? null),
            is_string($verifier) ? $this->sealer->open($verifier) : null,
            self::when($row['expires_at'] ?? null) ?? $now,
        );
    }

    public function connect(
        string $id,
        OAuthTokens $tokens,
        array $grantedScopes,
        ?string $account,
        DateTimeImmutable $at,
    ): Credential {
        return $this->change($id, function () use ($id, $tokens, $grantedScopes, $account, $at): void {
            $this->execute(
                'UPDATE credentials SET status = ?, granted_scopes = ?, account = ?, access_token_sealed = ?, '
                . 'refresh_token_sealed = ?, token_expires_at = ?, connected_at = ?, last_error = NULL WHERE id = ?',
                [
                    CredentialStatus::Connected->value,
                    self::json($grantedScopes),
                    $account,
                    $this->sealer->seal($tokens->accessToken),
                    $tokens->refreshToken === null ? null : $this->sealer->seal($tokens->refreshToken),
                    $tokens->expiresAt?->format(self::TIME),
                    $at->format(self::TIME),
                    $id,
                ],
            );
        }, 'connections.connection.connected');
    }

    public function setFields(
        string $id,
        array $secret,
        array $plain,
        ?DateTimeImmutable $expiresAt,
        DateTimeImmutable $at,
    ): Credential {
        return $this->change($id, function () use ($id, $secret, $plain, $expiresAt, $at): void {
            $this->execute(
                'UPDATE credentials SET status = ?, plain_fields = ?, secret_fields_set = ?, secret_fields_sealed = ?, '
                . 'expires_at = ?, connected_at = ?, last_error = NULL WHERE id = ?',
                [
                    CredentialStatus::Connected->value,
                    self::json((object) $plain),
                    self::json(array_keys($secret)),
                    $this->sealer->seal(self::json((object) $secret)),
                    $expiresAt?->format(self::TIME),
                    $at->format(self::TIME),
                    $id,
                ],
            );
        }, 'connections.connection.connected');
    }

    public function tokens(string $id): ?OAuthTokens
    {
        $row = $this->rows(
            'SELECT access_token_sealed, refresh_token_sealed, '
                . self::time('token_expires_at')
                . ' FROM credentials WHERE id = ?',
            [$id],
        )[0] ?? null;

        return $row === null ? null : $this->toTokens($row);
    }

    public function secretFields(string $id): array
    {
        $rows = $this->rows('SELECT secret_fields_sealed FROM credentials WHERE id = ?', [$id]);
        $sealed = $rows[0]['secret_fields_sealed'] ?? null;
        if (!is_string($sealed)) {
            return [];
        }
        $values = [];
        foreach (self::decode($this->sealer->open($sealed)) as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    public function refresh(
        string $id,
        DateTimeImmutable $before,
        callable $refresh,
    ): OAuthTokens|ProviderRefused|ProviderUnavailable|null {
        return $this->run(function () use (
            $id,
            $before,
            $refresh,
        ): OAuthTokens|ProviderRefused|ProviderUnavailable|null {
            $row = $this->rows(
                'SELECT access_token_sealed, refresh_token_sealed, ' . self::time('token_expires_at')
                . ' FROM credentials WHERE id = ? AND status = ? FOR UPDATE',
                [$id, CredentialStatus::Connected->value],
            )[0] ?? null;
            $tokens = $row === null ? null : $this->toTokens($row);
            if ($tokens === null || !$tokens->expiresBefore($before)) {
                return $tokens;
            }
            $new = $refresh($tokens);
            if ($new instanceof OAuthTokens) {
                $this->execute(
                    'UPDATE credentials SET access_token_sealed = ?, refresh_token_sealed = ?, token_expires_at '
                    . '= ? WHERE id = ?',
                    [
                        $this->sealer->seal($new->accessToken),
                        $new->refreshToken === null ? null : $this->sealer->seal($new->refreshToken),
                        $new->expiresAt?->format(self::TIME),
                        $id,
                    ],
                );
            }

            return $new;
        });
    }

    public function fail(string $id, string $reason, DateTimeImmutable $at): Credential
    {
        $this->run(function () use ($id, $reason, $at): void {
            $was = $this->rows('SELECT status FROM credentials WHERE id = ? FOR UPDATE', [$id])[0]['status'] ?? null;
            $this->execute(
                'UPDATE credentials SET status = ?, last_error = ? WHERE id = ?',
                [CredentialStatus::Failing->value, $reason, $id],
            );
            if ($was !== CredentialStatus::Failing->value) {
                $credential = $this->mustFind($id);
                $this->announce('connections.connection.failed', $credential);
                $this->events->record(
                    'connections.notification.requested',
                    $id,
                    Notices::failed($credential, $reason, $at),
                );
            }
        });

        return $this->mustFind($id);
    }

    public function used(string $id, DateTimeImmutable $at): void
    {
        $this->run(
            fn () => $this->execute(
                'UPDATE credentials SET last_used_at = ? WHERE id = ?',
                [$at->format(self::TIME), $id],
            ),
        );
    }

    public function grant(string $id, string $service): Credential
    {
        $this->run(function () use ($id, $service): void {
            $credential = $this->mustFind($id);
            $before = $this->rows(
                'SELECT credential_id FROM grants WHERE service = ? AND provider = ? FOR UPDATE',
                [$service, $credential->provider],
            )[0]['credential_id'] ?? null;
            if ($before === $id) {
                return;
            }
            $this->execute(
                'INSERT INTO grants (service, provider, credential_id) VALUES (?, ?, ?) '
                . 'ON CONFLICT (service, provider) DO UPDATE SET credential_id = excluded.credential_id',
                [$service, $credential->provider, $id],
            );
            if (is_string($before)) {
                $this->grantEvent('connections.grant.revoked', $before, $credential->provider, $service);
            }
            $this->grantEvent('connections.grant.given', $id, $credential->provider, $service);
        });

        return $this->mustFind($id);
    }

    public function revoke(string $id, string $service): Credential
    {
        $this->run(function () use ($id, $service): void {
            $credential = $this->mustFind($id);
            $this->execute('DELETE FROM grants WHERE service = ? AND credential_id = ?', [$service, $id]);
            $this->grantEvent('connections.grant.revoked', $id, $credential->provider, $service);
        });

        return $this->mustFind($id);
    }

    public function grantedTo(string $service, string $provider): ?Credential
    {
        return $this->find(
            'WHERE c.id = (SELECT credential_id FROM grants WHERE service = ? AND provider = ?)',
            [$service, $provider],
        )[0] ?? null;
    }

    public function disconnect(string $id): Credential
    {
        return $this->change($id, function () use ($id): void {
            $this->execute(
                'UPDATE credentials SET status = ?, granted_scopes = \'[]\', account = NULL, access_token_sealed '
                . '= NULL, '
                . 'refresh_token_sealed = NULL, token_expires_at = NULL, secret_fields_sealed = NULL, '
                . 'secret_fields_set = \'[]\', plain_fields = \'{}\', expires_at = NULL, connected_at = NULL, '
                . 'last_error = NULL WHERE id = ?',
                [CredentialStatus::NotConnected->value, $id],
            );
            $this->execute('DELETE FROM pending_connects WHERE credential_id = ?', [$id]);
        }, 'connections.connection.disconnected');
    }

    public function delete(string $id): void
    {
        $this->run(function () use ($id): void {
            $credential = $this->mustFind($id);
            foreach ($credential->grants as $service) {
                $this->grantEvent('connections.grant.revoked', $id, $credential->provider, $service);
            }
            $this->announce('connections.connection.deleted', $credential);
            $this->execute('DELETE FROM credentials WHERE id = ?', [$id]);
        });
    }

    public function dueReminders(DateTimeImmutable $now): array
    {
        $rows = $this->rows(
            'SELECT id, name, ' . self::time('expires_at') . ', '
            . "CASE WHEN expires_at <= CAST(:now2 AS timestamptz) + interval '2 days' THEN 2 ELSE 14 END AS days "
            . 'FROM credentials WHERE status <> :disconnected AND expires_at IS NOT NULL '
            . "AND expires_at <= CAST(:now14 AS timestamptz) + interval '14 days' ORDER BY expires_at",
            [
                'now2' => $now->format(self::TIME),
                'now14' => $now->format(self::TIME),
                'disconnected' => CredentialStatus::NotConnected->value,
            ],
        );
        $reminded = [];
        $last = $this->rows(
            'SELECT id, ' . self::time('reminded_for') . ', reminded_days FROM credentials '
            . 'WHERE reminded_for IS NOT NULL',
        );
        foreach ($last as $row) {
            $reminded[self::string($row['id'] ?? null)] = [$row['reminded_for'] ?? null, $row['reminded_days'] ?? null];
        }
        $due = [];
        foreach ($rows as $row) {
            $id = self::string($row['id'] ?? null);
            $days = is_numeric($row['days'] ?? null) ? (int) $row['days'] : 14;
            [$for, $step] = $reminded[$id] ?? [null, null];
            if ($for === ($row['expires_at'] ?? null) && is_numeric($step) && (int) $step <= $days) {
                continue;
            }
            $due[] = new Reminder(
                $id,
                self::string($row['name'] ?? null),
                self::when($row['expires_at'] ?? null) ?? $now,
                $days,
            );
        }

        return $due;
    }

    public function remind(Reminder $reminder): void
    {
        $this->run(function () use ($reminder): void {
            $this->execute(
                'UPDATE credentials SET reminded_for = ?, reminded_days = ? WHERE id = ?',
                [$reminder->expiresAt->format(self::TIME), $reminder->days, $reminder->credentialId],
            );
            $this->events->record(
                'connections.notification.requested',
                $reminder->credentialId,
                Notices::expiry($reminder, $this->clock->now()),
            );
        });
    }

    /**
     * A change of one connection with its event (`connections.connection.*`), in one transaction.
     *
     * @param callable(): void $change
     */
    private function change(string $id, callable $change, string $event): Credential
    {
        $this->run(function () use ($id, $change, $event): void {
            $change();
            $this->announce($event, $this->mustFind($id));
        });

        return $this->mustFind($id);
    }

    private function announce(string $type, Credential $credential): void
    {
        $this->events->record($type, $credential->id, [
            'id' => $credential->id,
            'provider' => $credential->provider,
            'account' => $credential->account,
            'services' => $credential->grants,
        ]);
    }

    private function grantEvent(string $type, string $id, string $provider, string $service): void
    {
        $this->events->record($type, $id, ['id' => $id, 'provider' => $provider, 'service' => $service]);
    }

    private function mustFind(string $id): Credential
    {
        return $this->find('WHERE c.id = ?', [$id])[0] ?? throw new RuntimeException('The connection is not stored');
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<Credential>
     */
    private function find(string $where, array $params): array
    {
        $rows = $this->rows(
            'SELECT ' . self::COLUMNS . ', ' . self::time('c.expires_at', 'expires_at') . ', '
            . self::time('c.created_at', 'created_at') . ', ' . self::time('c.connected_at', 'connected_at') . ', '
            . self::time('c.last_used_at', 'last_used_at') . ', '
            . '(SELECT COALESCE(json_agg(g.service ORDER BY g.service), \'[]\') FROM grants g WHERE '
            . 'g.credential_id = c.id) AS grants '
            . "FROM credentials c $where ORDER BY c.id",
            $params,
        );

        return array_map($this->toCredential(...), $rows);
    }

    /** @param array<array-key, mixed> $row */
    private function toCredential(array $row): Credential
    {
        $plain = self::decode($row['plain_fields'] ?? null);

        return new Credential(
            self::string($row['id'] ?? null),
            self::string($row['provider'] ?? null),
            self::string($row['name'] ?? null),
            Kind::tryFrom(self::string($row['kind'] ?? null)) ?? throw new RuntimeException(
                'A stored connection has no kind',
            ),
            self::strings($row['scopes'] ?? null),
            self::strings($row['granted_scopes'] ?? null),
            is_string($row['account'] ?? null) ? $row['account'] : null,
            CredentialStatus::tryFrom(self::string($row['status'] ?? null)) ?? CredentialStatus::NotConnected,
            self::when($row['expires_at'] ?? null),
            array_map(
                static fn (mixed $v): string => is_scalar($v) ? (string) $v : '',
                array_filter($plain, is_string(...), ARRAY_FILTER_USE_KEY),
            ),
            self::strings($row['secret_fields_set'] ?? null),
            self::when($row['created_at'] ?? null) ?? throw new RuntimeException('A stored connection has no time'),
            self::when($row['connected_at'] ?? null),
            self::when($row['last_used_at'] ?? null),
            is_string($row['last_error'] ?? null) ? $row['last_error'] : null,
            self::strings($row['grants'] ?? null),
        );
    }

    /** @param array<array-key, mixed> $row */
    private function toProvider(array $row): Provider
    {
        $key = self::string($row['key'] ?? null);
        $raw = $row['definition'] ?? null;
        $definition = is_string($raw) ? ProviderDefinition::from($key, self::decode($raw), $this->allowHttp) : null;

        return new Provider(
            $key,
            $definition instanceof ProviderDefinition ? $definition : null,
            is_string($row['client_id'] ?? null) ? $row['client_id'] : null,
            self::when($row['client_set_at'] ?? null),
        );
    }

    /** @param array<array-key, mixed> $row */
    private function toTokens(array $row): ?OAuthTokens
    {
        $access = $row['access_token_sealed'] ?? null;
        if (!is_string($access)) {
            return null;
        }
        $refresh = $row['refresh_token_sealed'] ?? null;

        return new OAuthTokens(
            $this->sealer->open($access),
            self::when($row['token_expires_at'] ?? null),
            is_string($refresh) ? $this->sealer->open($refresh) : null,
        );
    }

    /**
     * Runs `$work` in a transaction: its own, or the one already open.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function run(callable $work): mixed
    {
        $own = !$this->pdo->inTransaction();
        try {
            if ($own) {
                $this->pdo->beginTransaction();
            }
            $result = $work();
            if ($own) {
                $this->pdo->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($own) {
                $this->rollBackOwn();
            }
            throw new RuntimeException(
                'The connections could not be saved: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
    }

    /** The transaction this store opened, rolled back (beginTransaction may have failed: then none is open). */
    private function rollBackOwn(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /** @param array<int|string, mixed> $params */
    private function execute(string $sql, array $params): void
    {
        $this->pdo->prepare($sql)->execute($params);
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<array-key, mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params);

            return array_values(array_filter($statement->fetchAll(PDO::FETCH_ASSOC), is_array(...)));
        } catch (Throwable $exception) {
            throw new RuntimeException('The connections could not be read: ' . $exception->getMessage(), 0, $exception);
        }
    }

    private static function time(string $column, ?string $as = null): string
    {
        return "to_char($column AT TIME ZONE 'UTC', " . self::TEXT . ') AS ' . ($as ?? $column);
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<array-key, mixed> */
    private static function decode(mixed $json): array
    {
        try {
            $value = is_string($json) ? json_decode($json, true) : null;
        } catch (Throwable) {
            $value = null;
        }

        return is_array($value) ? $value : [];
    }

    /** @return list<string> */
    private static function strings(mixed $json): array
    {
        return array_values(array_filter(self::decode($json), is_string(...)));
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function when(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
