<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * Where connections keeps providers, connections, grants and waiting connects, secrets sealed.
 * A change that others may care about is announced (`connections.connection.*`,
 * `connections.grant.*`, `connections.notification.requested`) in the change's own transaction:
 * both are saved, or neither. It can be down, as a database can: that throws.
 */
interface Credentials
{
    /** @throws RuntimeException */
    public function provider(string $key): ?Provider;

    /**
     * @return list<Provider>
     * @throws RuntimeException
     */
    public function providers(): array;

    /**
     * Keeps `$definition` as the provider's confirmed one.
     *
     * @throws RuntimeException
     */
    public function confirmDefinition(ProviderDefinition $definition): Provider;

    /**
     * A new connection, with its client's secret (oauth2; null for fields).
     *
     * @throws RuntimeException
     */
    public function add(Credential $credential, ?string $clientSecret): Credential;

    /**
     * Replaces the connection's client (the app at its provider); its tokens stay until it is
     * connected again.
     *
     * @throws RuntimeException
     */
    public function setClient(string $id, string $clientId, string $clientSecret): Credential;

    /** @throws RuntimeException */
    public function clientSecret(string $id): ?string;

    /** @throws RuntimeException */
    public function credential(string $id): ?Credential;

    /**
     * @return list<Credential> oldest first
     * @throws RuntimeException
     */
    public function all(): array;

    /** @throws RuntimeException */
    public function rememberConnect(PendingConnect $pending): void;

    /**
     * The waiting connect, taken (it can be used once), or null when there is none or it expired.
     *
     * @throws RuntimeException
     */
    public function takeConnect(string $stateHash, DateTimeImmutable $now): ?PendingConnect;

    /**
     * Keeps the connection's tokens: connected now, announced (`connections.connection.connected`).
     *
     * @param list<string> $grantedScopes
     * @throws RuntimeException
     */
    public function connect(
        string $id,
        OAuthTokens $tokens,
        array $grantedScopes,
        ?string $account,
        DateTimeImmutable $at,
    ): Credential;

    /**
     * Keeps the connection's field values (the secret ones sealed): connected now, announced.
     *
     * @param array<string, string> $secret
     * @param array<string, string> $plain
     * @throws RuntimeException
     */
    public function setFields(
        string $id,
        array $secret,
        array $plain,
        ?DateTimeImmutable $expiresAt,
        DateTimeImmutable $at,
    ): Credential;

    /** @throws RuntimeException */
    public function tokens(string $id): ?OAuthTokens;

    /**
     * @return array<string, string> the values of the secret fields
     * @throws RuntimeException
     */
    public function secretFields(string $id): array;

    /**
     * Refreshes the connection's tokens, one refresh at a time: with the connection locked, the
     * tokens are read; when they still expire before `$before`, `$refresh` gets them and its new
     * tokens are kept. Callers waiting on the lock then find the new tokens and do not refresh.
     * Null: the connection has no tokens (any more).
     *
     * @param callable(OAuthTokens): (OAuthTokens|ProviderRefused|ProviderUnavailable) $refresh
     * @throws RuntimeException
     */
    public function refresh(
        string $id,
        DateTimeImmutable $before,
        callable $refresh,
    ): OAuthTokens|ProviderRefused|ProviderUnavailable|null;

    /**
     * Marks the connection failing with the provider's reason. Only a connection that was not
     * failing already is announced (`connections.connection.failed`) and notified about.
     *
     * @throws RuntimeException
     */
    public function fail(string $id, string $reason, DateTimeImmutable $at): Credential;

    /** @throws RuntimeException */
    public function used(string $id, DateTimeImmutable $at): void;

    /**
     * Grants the connection to the service, in place of the service's other connection of the
     * same provider, if any (that grant revoked). Announced.
     *
     * @throws RuntimeException
     */
    public function grant(string $id, string $service): Credential;

    /** @throws RuntimeException */
    public function revoke(string $id, string $service): Credential;

    /**
     * The connection is granted to the service and has the provider: the one the service gets.
     *
     * @throws RuntimeException
     */
    public function grantedTo(string $service, string $provider): ?Credential;

    /**
     * Forgets the tokens and field values; the grants stay. Announced.
     *
     * @throws RuntimeException
     */
    public function disconnect(string $id): Credential;

    /**
     * Deletes the connection with its secrets; its grants are revoked. Announced.
     *
     * @throws RuntimeException
     */
    public function delete(string $id): void;

    /**
     * Reminders due: connections whose known expiry is 14 days or 2 days away (or closer), not
     * reminded at that step yet for that expiry.
     *
     * @return list<Reminder>
     * @throws RuntimeException
     */
    public function dueReminders(DateTimeImmutable $now): array;

    /**
     * Asks the notifier to remind the owner (`connections.notification.requested`), and keeps
     * that it did.
     *
     * @throws RuntimeException
     */
    public function remind(Reminder $reminder): void;
}
