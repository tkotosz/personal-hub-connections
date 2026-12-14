<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\CredentialStatus;
use App\Domain\OAuthTokens;
use App\Domain\PendingConnect;
use App\Domain\Provider;
use App\Domain\ProviderDefinition;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\Reminder;
use App\Infrastructure\Notices;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The store in memory, for the application tests: what the PostgreSQL store keeps, kept in
 * arrays, secrets as they are (nothing leaves the process). What it would announce is listed in
 * `announced` (`<type> <subject>`), the notifications asked for in `notices`.
 */
final class InMemoryCredentials implements Credentials
{
    /** @var list<string> */
    public array $announced = [];

    /** @var list<array<string, string>> */
    public array $notices = [];

    /** @var array<string, Provider> */
    private array $providers = [];

    /** @var array<string, string> */
    private array $clientSecrets = [];

    /** @var array<string, Credential> */
    private array $credentials = [];

    /** @var array<string, OAuthTokens> */
    private array $tokens = [];

    /** @var array<string, array<string, string>> */
    private array $secretFields = [];

    /** @var array<string, PendingConnect> */
    private array $pending = [];

    /** @var array<string, string> the connection granted, by "<service> <provider>" */
    private array $grants = [];

    /** @var array<string, array{string, int}> the last reminder of a connection: for which expiry, at which step */
    private array $reminded = [];

    /** how many refreshes ran (a test of one refresh at a time) */
    public int $refreshes = 0;

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function provider(string $key): ?Provider
    {
        return $this->providers[$key] ?? null;
    }

    public function providers(): array
    {
        ksort($this->providers);

        return array_values($this->providers);
    }

    public function setClient(
        ProviderDefinition $definition,
        string $clientId,
        string $clientSecret,
        DateTimeImmutable $at,
    ): Provider {
        $this->clientSecrets[$definition->key] = $clientSecret;

        return $this->providers[$definition->key] = new Provider($definition->key, $definition, $clientId, $at);
    }

    public function confirmDefinition(ProviderDefinition $definition): Provider
    {
        $old = $this->providers[$definition->key] ?? null;

        return $this->providers[$definition->key] = new Provider(
            $definition->key,
            $definition,
            $old?->clientId,
            $old?->clientSetAt,
        );
    }

    public function clientSecret(string $provider): ?string
    {
        return $this->clientSecrets[$provider] ?? null;
    }

    public function add(Credential $credential): Credential
    {
        $id = Uuid7::at($credential->createdAt);
        $this->credentials[$id] = $this->with($credential, ['id' => $id]);

        return $this->mustFind($id);
    }

    public function credential(string $id): ?Credential
    {
        return isset($this->credentials[$id]) ? $this->mustFind($id) : null;
    }

    public function all(): array
    {
        ksort($this->credentials);

        return array_map($this->mustFind(...), array_keys($this->credentials));
    }

    public function rememberConnect(PendingConnect $pending): void
    {
        $this->pending[$pending->stateHash] = $pending;
    }

    public function takeConnect(string $stateHash, DateTimeImmutable $now): ?PendingConnect
    {
        $pending = $this->pending[$stateHash] ?? null;
        unset($this->pending[$stateHash]);

        return $pending !== null && $pending->expiresAt > $now ? $pending : null;
    }

    public function connect(
        string $id,
        OAuthTokens $tokens,
        array $grantedScopes,
        ?string $account,
        DateTimeImmutable $at,
    ): Credential {
        $this->tokens[$id] = $tokens;
        $this->credentials[$id] = $this->with($this->mustFind($id), [
            'status' => CredentialStatus::Connected,
            'grantedScopes' => $grantedScopes,
            'account' => $account,
            'connectedAt' => $at,
            'lastError' => null,
        ]);
        $this->announced[] = "connections.connection.connected $id";

        return $this->mustFind($id);
    }

    public function setFields(
        string $id,
        array $secret,
        array $plain,
        ?DateTimeImmutable $expiresAt,
        DateTimeImmutable $at,
    ): Credential {
        $this->secretFields[$id] = $secret;
        $this->credentials[$id] = $this->with($this->mustFind($id), [
            'status' => CredentialStatus::Connected,
            'plainFields' => $plain,
            'secretFieldsSet' => array_keys($secret),
            'expiresAt' => $expiresAt,
            'connectedAt' => $at,
            'lastError' => null,
        ]);
        $this->announced[] = "connections.connection.connected $id";

        return $this->mustFind($id);
    }

    public function tokens(string $id): ?OAuthTokens
    {
        return $this->tokens[$id] ?? null;
    }

    public function secretFields(string $id): array
    {
        return $this->secretFields[$id] ?? [];
    }

    public function refresh(
        string $id,
        DateTimeImmutable $before,
        callable $refresh,
    ): OAuthTokens|ProviderRefused|ProviderUnavailable|null {
        $tokens = $this->mustFind($id)->status === CredentialStatus::Connected ? ($this->tokens[$id] ?? null) : null;
        if ($tokens === null || !$tokens->expiresBefore($before)) {
            return $tokens;
        }
        ++$this->refreshes;
        $new = $refresh($tokens);
        if ($new instanceof OAuthTokens) {
            $this->tokens[$id] = $new;
        }

        return $new;
    }

    public function fail(string $id, string $reason, DateTimeImmutable $at): Credential
    {
        $was = $this->mustFind($id)->status;
        $this->credentials[$id] = $this->with(
            $this->mustFind($id),
            ['status' => CredentialStatus::Failing, 'lastError' => $reason],
        );
        if ($was !== CredentialStatus::Failing) {
            $this->announced[] = "connections.connection.failed $id";
            $this->announced[] = "connections.notification.requested $id";
            $this->notices[] = Notices::failed($this->mustFind($id), $reason, $at);
        }

        return $this->mustFind($id);
    }

    public function used(string $id, DateTimeImmutable $at): void
    {
        $this->credentials[$id] = $this->with($this->mustFind($id), ['lastUsedAt' => $at]);
    }

    public function grant(string $id, string $service): Credential
    {
        $provider = $this->mustFind($id)->provider;
        $before = $this->grants["$service $provider"] ?? null;
        if ($before !== $id) {
            $this->grants["$service $provider"] = $id;
            if ($before !== null) {
                $this->announced[] = "connections.grant.revoked $before";
            }
            $this->announced[] = "connections.grant.given $id";
        }

        return $this->mustFind($id);
    }

    public function revoke(string $id, string $service): Credential
    {
        $provider = $this->mustFind($id)->provider;
        if (($this->grants["$service $provider"] ?? null) === $id) {
            unset($this->grants["$service $provider"]);
            $this->announced[] = "connections.grant.revoked $id";
        }

        return $this->mustFind($id);
    }

    public function grantedTo(string $service, string $provider): ?Credential
    {
        $id = $this->grants["$service $provider"] ?? null;

        return $id === null ? null : $this->credential($id);
    }

    public function disconnect(string $id): Credential
    {
        unset($this->tokens[$id], $this->secretFields[$id]);
        $this->pending = array_filter($this->pending, static fn (PendingConnect $p): bool => $p->credentialId !== $id);
        $this->credentials[$id] = $this->with($this->mustFind($id), [
            'status' => CredentialStatus::NotConnected,
            'grantedScopes' => [],
            'account' => null,
            'plainFields' => [],
            'secretFieldsSet' => [],
            'expiresAt' => null,
            'connectedAt' => null,
            'lastError' => null,
        ]);
        $this->announced[] = "connections.connection.disconnected $id";

        return $this->mustFind($id);
    }

    public function delete(string $id): void
    {
        foreach ($this->mustFind($id)->grants as $ignored) {
            $this->announced[] = "connections.grant.revoked $id";
        }
        $this->announced[] = "connections.connection.deleted $id";
        $this->grants = array_filter($this->grants, static fn (string $granted): bool => $granted !== $id);
        unset($this->credentials[$id], $this->tokens[$id], $this->secretFields[$id]);
    }

    public function dueReminders(DateTimeImmutable $now): array
    {
        $due = [];
        foreach ($this->all() as $credential) {
            $expires = $credential->expiresAt;
            if (
                $expires === null
                || $credential->status === CredentialStatus::NotConnected
                || $expires > $now->modify('+14 days')
            ) {
                continue;
            }
            $days = $expires <= $now->modify('+2 days') ? 2 : 14;
            [$for, $step] = $this->reminded[$credential->id] ?? ['', 99];
            if ($for === $expires->format(DATE_ATOM) && $step <= $days) {
                continue;
            }
            $due[] = new Reminder($credential->id, $credential->name, $expires, $days);
        }

        return $due;
    }

    public function remind(Reminder $reminder): void
    {
        $this->reminded[$reminder->credentialId] = [$reminder->expiresAt->format(DATE_ATOM), $reminder->days];
        $this->announced[] = "connections.notification.requested $reminder->credentialId";
        $this->notices[] = Notices::expiry($reminder, $this->clock->now());
    }

    private function mustFind(string $id): Credential
    {
        $credential = $this->credentials[$id];
        $grants = [];
        foreach ($this->grants as $key => $granted) {
            if ($granted === $id) {
                $grants[] = explode(' ', $key)[0];
            }
        }
        sort($grants);

        return $this->with($credential, ['grants' => $grants]);
    }

    /** @param array<string, mixed> $changes */
    private function with(Credential $credential, array $changes): Credential
    {
        $values = get_object_vars($credential);

        // @phpstan-ignore argument.type (the same constructor's own values, some replaced)
        return new Credential(...array_merge($values, $changes));
    }
}
