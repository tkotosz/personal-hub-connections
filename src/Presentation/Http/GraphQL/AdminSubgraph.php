<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\CompleteConnect\CompleteConnect;
use App\Application\CompleteConnect\Data\ConnectToComplete;
use App\Application\ConfirmProviderDefinition\ConfirmProviderDefinition;
use App\Application\ConfirmProviderDefinition\Data\ProviderToConfirm;
use App\Application\ConnectCredential\ConnectCredential;
use App\Application\ConnectCredential\Data\ConnectStarted;
use App\Application\ConnectCredential\Data\CredentialToConnect;
use App\Application\CreateCredential\CreateCredential;
use App\Application\CreateCredential\Data\NewCredential;
use App\Application\DeleteCredential\Data\CredentialToDelete;
use App\Application\DeleteCredential\Data\Deleted;
use App\Application\DeleteCredential\DeleteCredential;
use App\Application\DisconnectCredential\Data\CredentialToDisconnect;
use App\Application\DisconnectCredential\DisconnectCredential;
use App\Application\GrantCredential\Data\GrantToGive;
use App\Application\GrantCredential\GrantCredential;
use App\Application\ReadStatus\Data\StatusQuery;
use App\Application\ReadStatus\ReadModel\ConnectionsStatus;
use App\Application\ReadStatus\ReadModel\NeedView;
use App\Application\ReadStatus\ReadModel\ProviderView;
use App\Application\ReadStatus\ReadStatus;
use App\Application\RevokeGrant\Data\GrantToRevoke;
use App\Application\RevokeGrant\RevokeGrant;
use App\Application\SetCredentialClient\Data\ClientToSet;
use App\Application\SetCredentialClient\SetCredentialClient;
use App\Application\SetCredentialFields\Data\FieldsToSet;
use App\Application\SetCredentialFields\SetCredentialFields;
use App\Domain\ClientMissing;
use App\Domain\Credential;
use App\Domain\InvalidClient;
use App\Domain\InvalidDefinition;
use App\Domain\InvalidFields;
use App\Domain\InvalidName;
use App\Domain\InvalidScopes;
use App\Domain\MissingScopes;
use App\Domain\NoSuchGrant;
use App\Domain\NotConfirmed;
use App\Domain\NotNeeded;
use App\Domain\Provider;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\UnknownCredential;
use App\Domain\UnknownProvider;
use App\Domain\UnknownState;
use App\Domain\WrongKind;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Safe\Exceptions\DatetimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;
use function Safe\json_encode;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`): each field resolved by running a use
 * case. Expected problems come back as `userErrors`; a store that is down (a `BrokenPipe`) is a
 * GraphQL error, as the conventions say. No secret ever goes into an answer.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.connectionsStatus' => fn (): array => $this->status(),
                'Mutation.confirmProviderDefinition' => fn (mixed $root, array $args): array => $this->provider(
                    $this->pipelines->run(
                        ConfirmProviderDefinition::class,
                        new ProviderToConfirm(self::text(self::input($args), 'provider')),
                    ),
                ),
                'Mutation.createCredential' => fn (mixed $root, array $args): array => $this->credential(
                    $this->pipelines->run(CreateCredential::class, new NewCredential(
                        self::text(self::input($args), 'provider'),
                        self::text(self::input($args), 'name'),
                        is_array(self::input($args)['scopes'] ?? null) ? self::input($args)['scopes'] : [],
                        self::text(self::input($args), 'clientId'),
                        self::text(self::input($args), 'clientSecret'),
                    )),
                ),
                'Mutation.setCredentialClient' => fn (mixed $root, array $args): array => $this->credential(
                    $this->pipelines->run(SetCredentialClient::class, new ClientToSet(
                        self::text(self::input($args), 'id'),
                        self::text(self::input($args), 'clientId'),
                        self::text(self::input($args), 'clientSecret'),
                    )),
                ),
                'Mutation.connectCredential' => fn (mixed $root, array $args): array => $this->connect(
                    $this->pipelines->run(ConnectCredential::class, new CredentialToConnect(self::text($args, 'id'))),
                ),
                'Mutation.completeCredentialConnect' => fn (mixed $root, array $args): array => $this->credential(
                    $this->pipelines->run(CompleteConnect::class, new ConnectToComplete(
                        self::text(self::input($args), 'state'),
                        self::text(self::input($args), 'code'),
                        is_string(self::input($args)['scope'] ?? null) ? self::input($args)['scope'] : null,
                    )),
                ),
                'Mutation.setCredentialFields' => fn (mixed $root, array $args): array => $this->setFields(
                    self::input($args),
                ),
                'Mutation.grantCredential' => fn (mixed $root, array $args): array => $this->credential(
                    $this->pipelines->run(GrantCredential::class, new GrantToGive(
                        self::text(self::input($args), 'id'),
                        self::text(self::input($args), 'service'),
                    )),
                ),
                'Mutation.revokeCredentialGrant' => fn (mixed $root, array $args): array => $this->credential(
                    $this->pipelines->run(RevokeGrant::class, new GrantToRevoke(
                        self::text(self::input($args), 'id'),
                        self::text(self::input($args), 'service'),
                    )),
                ),
                'Mutation.disconnectCredential' => fn (mixed $root, array $args): array => $this->credential(
                    $this->pipelines->run(
                        DisconnectCredential::class,
                        new CredentialToDisconnect(self::text($args, 'id')),
                    ),
                ),
                'Mutation.deleteCredential' => fn (mixed $root, array $args): array => $this->deleted(
                    $this->pipelines->run(DeleteCredential::class, new CredentialToDelete(self::text($args, 'id'))),
                ),
            ],
        );
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $status = $this->pipelines->run(ReadStatus::class, new StatusQuery());
        if ($status instanceof BrokenPipe) {
            throw new RuntimeException('The connections could not be read', 0, $status->exception);
        }

        return self::statusOf($status);
    }

    /** @return array<string, mixed> */
    private static function statusOf(ConnectionsStatus $status): array
    {
        $needs = [];
        foreach ($status->providers as $provider) {
            foreach ($provider->needs as $need) {
                $needs[$provider->key][$need->service] = $need->scopes;
            }
        }

        return [
            'providers' => array_map(self::providerView(...), $status->providers),
            'credentials' => array_map(
                static fn (Credential $c): array => self::credentialOf(
                    $c,
                    $status->providers,
                    $needs[$c->provider] ?? [],
                ),
                $status->credentials,
            ),
            'problems' => $status->problems,
        ];
    }

    /** @return array<string, mixed> */
    private static function providerView(ProviderView $view): array
    {
        $definition = $view->definition;

        return [
            'key' => $view->key,
            'name' => $definition?->name,
            'kind' => $definition === null ? null : strtoupper($definition->kind->value),
            'grant' => $definition?->grant === null ? null : strtoupper($definition->grant->value),
            'state' => strtoupper($view->state->value),
            'problem' => $view->problem,
            'definition' => $definition === null ? null : json_encode(
                $definition->normalized(),
                JSON_UNESCAPED_SLASHES,
            ),
            'offeredDefinition' => $view->offered === null ? null : json_encode(
                $view->offered->normalized(),
                JSON_UNESCAPED_SLASHES,
            ),
            'definedBy' => $view->definedBy,
            'fields' => array_map(
                static fn ($f): array => ['name' => $f->name, 'label' => $f->label, 'secret' => $f->secret],
                $definition->fields ?? [],
            ),
            'expires' => $definition->expires ?? false,
            'needs' => array_map(
                static fn (NeedView $n): array => [
                    'service' => $n->service,
                    'scopes' => $n->scopes,
                    'credentialId' => $n->credentialId,
                ],
                $view->needs,
            ),
        ];
    }

    /**
     * @param list<ProviderView> $providers to know which fields are secret
     * @param array<string, list<string>> $needs the scopes each service needs of its provider
     * @return array<string, mixed>
     */
    private static function credentialOf(Credential $credential, array $providers, array $needs): array
    {
        $specs = [];
        foreach ($providers as $provider) {
            if ($provider->key === $credential->provider) {
                $specs = $provider->definition->fields ?? [];
            }
        }
        $fields = [];
        foreach ($specs as $spec) {
            $set = $spec->secret ? in_array($spec->name, $credential->secretFieldsSet, true) : isset(
                $credential->plainFields[$spec->name],
            );
            $fields[] = [
                'name' => $spec->name,
                'value' => $spec->secret ? null : ($credential->plainFields[$spec->name] ?? null),
                'secret' => $spec->secret,
                'set' => $set,
            ];
        }
        $has = $credential->effectiveScopes();

        return [
            'id' => $credential->id,
            'provider' => $credential->provider,
            'name' => $credential->name,
            'kind' => strtoupper($credential->kind->value),
            'clientId' => $credential->clientId,
            'status' => strtoupper($credential->status->value),
            'scopes' => $credential->scopes,
            'grantedScopes' => $credential->grantedScopes,
            'account' => $credential->account,
            'fields' => $fields,
            'expiresAt' => self::time($credential->expiresAt),
            'connectedAt' => self::time($credential->connectedAt),
            'lastUsedAt' => self::time($credential->lastUsedAt),
            'lastError' => $credential->lastError,
            'createdAt' => self::time($credential->createdAt),
            'grants' => array_map(static fn (string $service): array => [
                'service' => $service,
                'missingScopes' => array_values(array_diff($needs[$service] ?? [], $has)),
                'extraScopes' => array_values(array_diff($has, $needs[$service] ?? [])),
            ], $credential->grants),
        ];
    }

    /**
     * One credential, shown as the status shows it (with its provider's fields and the needs).
     *
     * @return array<string, mixed>
     */
    private function shown(Credential $credential): array
    {
        $status = $this->pipelines->run(ReadStatus::class, new StatusQuery());
        if ($status instanceof BrokenPipe) {
            throw new RuntimeException('The connections could not be read', 0, $status->exception);
        }
        $needs = [];
        foreach ($status->providers as $provider) {
            foreach ($provider->needs as $need) {
                if ($provider->key === $credential->provider) {
                    $needs[$need->service] = $need->scopes;
                }
            }
        }

        return self::credentialOf($credential, $status->providers, $needs);
    }

    /** @return array<string, mixed> */
    private function provider(mixed $result): array
    {
        if ($result instanceof Provider) {
            $status = $this->pipelines->run(ReadStatus::class, new StatusQuery());
            if ($status instanceof BrokenPipe) {
                throw new RuntimeException('The connections could not be read', 0, $status->exception);
            }
            foreach ($status->providers as $view) {
                if ($view->key === $result->key) {
                    return ['provider' => self::providerView($view), 'userErrors' => []];
                }
            }
        }

        return ['provider' => null, 'userErrors' => [self::userError($result)]];
    }

    /** @return array<string, mixed> */
    private function credential(mixed $result): array
    {
        return $result instanceof Credential
            ? ['credential' => $this->shown($result), 'userErrors' => []]
            : ['credential' => null, 'userErrors' => [self::userError($result)]];
    }

    /** @return array<string, mixed> */
    private function connect(mixed $result): array
    {
        return $result instanceof ConnectStarted
            ? [
                'credential' => $this->shown($result->credential),
                'authorizeUrl' => $result->authorizeUrl,
                'userErrors' => [],
            ]
            : ['credential' => null, 'authorizeUrl' => null, 'userErrors' => [self::userError($result)]];
    }

    /** @return array<string, mixed> */
    private function deleted(mixed $result): array
    {
        return $result instanceof Deleted
            ? ['deletedId' => $result->id, 'userErrors' => []]
            : ['deletedId' => null, 'userErrors' => [self::userError($result)]];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<string, mixed>
     */
    private function setFields(array $input): array
    {
        $values = [];
        foreach (is_array($input['values'] ?? null) ? $input['values'] : [] as $value) {
            if (is_array($value) && is_string($value['name'] ?? null) && is_string($value['value'] ?? null)) {
                $values[$value['name']] = $value['value'];
            }
        }
        $expiresAt = null;
        if (is_string($input['expiresAt'] ?? null)) {
            try {
                $expiresAt = new SafeDateTimeImmutable($input['expiresAt'])->setTimezone(new DateTimeZone('UTC'));
            } catch (DatetimeException) {
                return ['credential' => null, 'userErrors' => [[
                    'path' => ['input', 'expiresAt'],
                    'code' => 'INVALID_EXPIRY',
                    'message' => 'The expiry is not a date and time.',
                ]]];
            }
        }

        return $this->credential($this->pipelines->run(
            SetCredentialFields::class,
            new FieldsToSet(self::text($input, 'id'), $values, $expiresAt),
        ));
    }

    /**
     * A domain error as a user error; a broken store, a GraphQL error.
     *
     * @return array{path: list<string>|null, code: string, message: string}
     */
    private static function userError(mixed $error): array
    {
        [$path, $code, $message] = match (true) {
            $error instanceof BrokenPipe => throw new RuntimeException(
                'The connections could not be saved',
                0,
                $error->exception,
            ),
            $error instanceof UnknownProvider => [
                ['input', 'provider'],
                'UNKNOWN_PROVIDER',
                "No service defines the provider $error->provider.",
            ],
            $error instanceof InvalidDefinition => [
                ['input', 'provider'],
                'INVALID_DEFINITION',
                "The provider's definition is no use: $error->reason.",
            ],
            $error instanceof WrongKind => [null, 'WRONG_KIND', "This is only for $error->expected providers."],
            $error instanceof InvalidClient => [
                ['input', $error->field],
                'INVALID_CLIENT',
                'The client id and secret are 1 to 500 characters each.',
            ],
            $error instanceof InvalidName => [['input', 'name'], 'INVALID_NAME', 'A name is 1 to 80 characters.'],
            $error instanceof InvalidScopes => [
                ['input', 'scopes'],
                'INVALID_SCOPES',
                "The scopes are no scopes: $error->reason.",
            ],
            $error instanceof InvalidFields => [
                ['input', 'values'],
                'INVALID_FIELDS',
                "The values do not fit the provider: $error->reason.",
            ],
            $error instanceof UnknownCredential => [['id'], 'NOT_FOUND', 'No such connection.'],
            $error instanceof ClientMissing => [null, 'CLIENT_MISSING', 'Enter the connection\'s client first.'],
            $error instanceof NotConfirmed => [
                null,
                'DEFINITION_NOT_CONFIRMED',
                "Confirm the provider's definition first.",
            ],
            $error instanceof UnknownState => [
                ['input', 'state'],
                'CONNECT_EXPIRED',
                'This connect is not waiting (used, or older than 10 minutes): connect again.',
            ],
            $error instanceof ProviderRefused => [null, 'PROVIDER_REFUSED', "The provider refused: $error->reason."],
            $error instanceof ProviderUnavailable => [
                null,
                'PROVIDER_UNAVAILABLE',
                'The provider did not answer: try again later.',
            ],
            $error instanceof NotNeeded => [
                ['input', 'service'],
                'NOT_NEEDED',
                "$error->service does not list $error->provider in its connections.yaml.",
            ],
            $error instanceof MissingScopes => [
                ['input', 'id'],
                'MISSING_SCOPES',
                "$error->service needs scopes the connection lacks: " . implode(', ', $error->scopes) . '.',
            ],
            $error instanceof NoSuchGrant => [
                ['input', 'service'],
                'NOT_GRANTED',
                "The connection is not granted to $error->service.",
            ],
            default => throw new RuntimeException('An unexpected result: ' . get_debug_type($error)),
        };

        return ['path' => $path, 'code' => $code, 'message' => $message];
    }

    /**
     * @param array<array-key, mixed> $args
     * @return array<array-key, mixed>
     */
    private static function input(array $args): array
    {
        return is_array($args['input'] ?? null) ? $args['input'] : [];
    }

    /** @param array<array-key, mixed> $values */
    private static function text(array $values, string $name): string
    {
        return is_string($values[$name] ?? null) ? $values[$name] : '';
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
