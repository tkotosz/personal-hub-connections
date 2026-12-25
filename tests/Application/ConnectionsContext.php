<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CompleteConnect\CompleteConnect;
use App\Application\CompleteConnect\Data\ConnectToComplete;
use App\Application\ConfirmProviderDefinition\ConfirmProviderDefinition;
use App\Application\ConfirmProviderDefinition\Data\ProviderToConfirm;
use App\Application\ConnectCredential\ConnectCredential;
use App\Application\ConnectCredential\Data\ConnectStarted;
use App\Application\ConnectCredential\Data\CredentialToConnect;
use App\Application\CreateCredential\CreateCredential;
use App\Application\CreateCredential\Data\NewCredential;
use App\Application\DisconnectCredential\Data\CredentialToDisconnect;
use App\Application\DisconnectCredential\DisconnectCredential;
use App\Application\GrantCredential\Data\GrantToGive;
use App\Application\GrantCredential\GrantCredential;
use App\Application\SetCredentialFields\Data\FieldsToSet;
use App\Application\SetCredentialFields\SetCredentialFields;
use App\Domain\Credential;
use App\Domain\CredentialStatus;
use App\Domain\Provider;
use App\Domain\UnknownProvider;
use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Infrastructure\InMemory\InMemoryCredentials;
use App\Infrastructure\InMemory\InMemoryOAuthClient;
use App\Infrastructure\InMemory\SettableClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use DateTimeZone;
use LogicException;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\parse_url;

/**
 * Steps more than one feature uses: the providers the services offer and what they need, the
 * owner's clients, connections, connects and grants made before the scenario's use case, time
 * passing, and what is kept and announced.
 */
final class ConnectionsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCatalog $catalog,
        private readonly InMemoryCredentials $credentials,
        private readonly InMemoryOAuthClient $oauth,
        private readonly SettableClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    /**
     * Strava's definition, as a service's connections.yaml gives it.
     *
     * @return array<string, mixed>
     */
    public static function strava(): array
    {
        return [
            'name' => 'Strava',
            'kind' => 'oauth2',
            'authorize_url' => 'https://www.strava.com/oauth/authorize',
            'token_url' => 'https://www.strava.com/oauth/token',
            'scope_separator' => ',',
            'authorize_params' => ['approval_prompt' => 'force'],
            'account' => 'athlete.firstname',
        ];
    }

    #[Given('the service :service offers the oauth2 provider :key')]
    public function theServiceOffersTheOAuth2Provider(string $service, string $key): void
    {
        $this->catalog->offer($service, $key, ['name' => ucfirst($key)] + self::strava());
    }

    #[Given('the service :service offers the oauth2 provider :key with PKCE')]
    public function theServiceOffersTheOAuth2ProviderWithPkce(string $service, string $key): void
    {
        $this->catalog->offer($service, $key, [
            'name' => ucfirst($key),
            'kind' => 'oauth2',
            'authorize_url' => 'https://accounts.example/o/oauth2/auth',
            'token_url' => 'https://accounts.example/token',
            'pkce' => true,
            'authorize_params' => ['access_type' => 'offline', 'prompt' => 'consent'],
        ]);
    }

    #[Given('the service :service offers the oauth2 provider :key with plain PKCE')]
    public function theServiceOffersTheOAuth2ProviderWithPlainPkce(string $service, string $key): void
    {
        $this->catalog->offer($service, $key, ['name' => ucfirst($key), 'pkce' => 'plain'] + self::strava());
    }

    #[Given('the service :service offers the oauth2 provider :key with client credentials')]
    public function theServiceOffersTheOAuth2ProviderWithClientCredentials(string $service, string $key): void
    {
        $this->catalog->offer($service, $key, [
            'name' => ucfirst($key),
            'kind' => 'oauth2',
            'grant' => 'client_credentials',
            'token_url' => 'https://api.example/token',
        ]);
    }

    #[Given('the service :service offers the fields provider :key with the secret field :field')]
    public function theServiceOffersTheFieldsProvider(string $service, string $key, string $field): void
    {
        $this->catalog->offer($service, $key, [
            'name' => ucfirst($key),
            'kind' => 'fields',
            'fields' => [['name' => $field, 'label' => ucfirst($field), 'secret' => true]],
        ]);
    }

    #[Given('the service :service offers the fields provider :key with the secret field :field and an expiry')]
    public function theServiceOffersTheFieldsProviderWithAnExpiry(string $service, string $key, string $field): void
    {
        $this->catalog->offer($service, $key, [
            'name' => ucfirst($key),
            'kind' => 'fields',
            'fields' => [['name' => $field, 'label' => ucfirst($field), 'secret' => true]],
            'expires' => true,
        ]);
    }

    #[Given('the service :service offers the fields provider :key with the secret field :field sent as bearer')]
    public function theServiceOffersTheFieldsProviderSentAsBearer(string $service, string $key, string $field): void
    {
        $this->catalog->offer($service, $key, [
            'name' => ucfirst($key),
            'kind' => 'fields',
            'fields' => [['name' => $field, 'label' => ucfirst($field), 'secret' => true]],
            'apply' => "bearer:$field",
        ]);
    }

    #[Given('the service :service offers a broken provider :key')]
    public function theServiceOffersABrokenProvider(string $service, string $key): void
    {
        $this->catalog->offer(
            $service,
            $key,
            ['name' => 'Broken', 'kind' => 'oauth2', 'token_url' => 'http://insecure.example/token'],
        );
    }

    #[Given('the service :service offers :key with the token address :url')]
    public function theServiceOffersWithTheTokenAddress(string $service, string $key, string $url): void
    {
        $this->catalog->definedBy[$key] = [];
        $this->catalog->offer($service, $key, ['token_url' => $url] + self::strava());
    }

    #[Given('the service :service needs :provider with the scopes :scopes')]
    public function theServiceNeedsWithTheScopes(string $service, string $provider, string $scopes): void
    {
        $this->catalog->need($service, $provider, explode(',', $scopes));
    }

    #[Given('the service :service needs :provider')]
    public function theServiceNeeds(string $service, string $provider): void
    {
        $this->catalog->need($service, $provider);
    }

    #[Given('the owner confirmed the definition of :provider')]
    public function theOwnerConfirmedTheDefinitionOf(string $provider): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(ConfirmProviderDefinition::class, new ProviderToConfirm($provider)),
            Provider::class,
        );
    }

    #[Given('the owner made the connection :name at :provider with the scopes :scopes')]
    public function theOwnerMadeTheConnectionWithTheScopes(string $name, string $provider, string $scopes): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(CreateCredential::class, new NewCredential(
                $provider,
                $name,
                explode(',', $scopes),
                'client-1',
                'secret-1',
            )),
            Credential::class,
        );
    }

    #[Given('the owner made the connection :name at :provider')]
    public function theOwnerMadeTheConnection(string $name, string $provider): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(
                CreateCredential::class,
                new NewCredential($provider, $name, [], 'client-1', 'secret-1'),
            ),
            Credential::class,
        );
    }

    #[Given(':name is connected')]
    public function isConnected(string $name): void
    {
        $started = $this->pipelines->run(ConnectCredential::class, new CredentialToConnect($this->named($name)->id));
        Assert::isInstanceOf($started, ConnectStarted::class);
        $this->oauth->codes[] = 'code-ok';
        Assert::isInstanceOf(
            $this->pipelines->run(
                CompleteConnect::class,
                new ConnectToComplete(self::state((string) $started->authorizeUrl), 'code-ok', null),
            ),
            Credential::class,
        );
    }

    #[Given(':name is granted to :service')]
    public function isGrantedTo(string $name, string $service): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(GrantCredential::class, new GrantToGive($this->named($name)->id, $service)),
            Credential::class,
        );
    }

    #[Given('the owner entered the value :value for :field of :name, expiring on :date')]
    public function theOwnerEnteredTheValueExpiring(string $value, string $field, string $name, string $date): void
    {
        $this->lastResult->value = $this->pipelines->run(
            SetCredentialFields::class,
            new FieldsToSet($this->named($name)->id, [$field => $value], new DateTimeImmutable($date . 'T00:00:00Z')),
        );
        Assert::isInstanceOf($this->lastResult->value, Credential::class);
    }

    #[Given('the owner entered the value :value for :field of :name')]
    public function theOwnerEnteredTheValue(string $value, string $field, string $name): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(
                SetCredentialFields::class,
                new FieldsToSet($this->named($name)->id, [$field => $value], null),
            ),
            Credential::class,
        );
    }

    #[Given('the owner disconnected :name')]
    public function theOwnerDisconnected(string $name): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(DisconnectCredential::class, new CredentialToDisconnect($this->named($name)->id)),
            Credential::class,
        );
    }

    #[Given(':count minutes pass')]
    public function minutesPass(int $count): void
    {
        $this->clock->move("+$count minutes");
    }

    #[Given(':count days pass')]
    public function daysPass(int $count): void
    {
        $this->clock->move("+$count days");
    }

    #[Given(':hours hours pass')]
    public function hoursPass(int $hours): void
    {
        $this->clock->move("+$hours hours");
    }

    #[Given(':hours hours and :minutes minutes pass')]
    public function hoursAndMinutesPass(int $hours, int $minutes): void
    {
        $this->clock->move("+$hours hours +$minutes minutes");
    }

    #[Given('the provider will refuse the next request')]
    public function theProviderWillRefuseTheNextRequest(): void
    {
        $this->oauth->refuseNext();
    }

    #[Given('the provider will not answer the next request')]
    public function theProviderWillNotAnswerTheNextRequest(): void
    {
        $this->oauth->downNext();
    }

    #[Then('the connection :name is not connected')]
    public function theConnectionIsNotConnected(string $name): void
    {
        Assert::same($this->named($name)->status, CredentialStatus::NotConnected);
        Assert::null($this->credentials->tokens($this->named($name)->id));
    }

    #[Then('the connection :name is connected')]
    public function theConnectionIsConnected(string $name): void
    {
        Assert::same($this->named($name)->status, CredentialStatus::Connected);
    }

    #[Then('the connection :name is failing')]
    public function theConnectionIsFailing(string $name): void
    {
        Assert::same($this->named($name)->status, CredentialStatus::Failing);
    }

    #[Then(':name is now granted to :service')]
    public function isGrantedToCheck(string $name, string $service): void
    {
        Assert::inArray($service, $this->named($name)->grants);
    }

    #[Then(':name is now granted to no service')]
    public function isGrantedToNobody(string $name): void
    {
        Assert::same($this->named($name)->grants, []);
    }

    #[Then('the connection :name has the client :id')]
    public function theConnectionHasTheClient(string $name, string $id): void
    {
        Assert::same($this->named($name)->clientId, $id);
    }

    #[Then('the definition of :provider is confirmed')]
    public function theDefinitionIsConfirmed(string $provider): void
    {
        Assert::notNull($this->credentials->provider($provider)?->definition);
    }

    #[Then('it is refused as an unknown provider')]
    public function itIsRefusedAsAnUnknownProvider(): void
    {
        Assert::isInstanceOf($this->lastResult->value, UnknownProvider::class);
    }

    #[Then('it is announced as :what')]
    public function itIsAnnouncedAs(string $what): void
    {
        $type = match ($what) {
            'connected' => 'connections.connection.connected',
            'disconnected' => 'connections.connection.disconnected',
            'deleted' => 'connections.connection.deleted',
            'given' => 'connections.grant.given',
            'revoked' => 'connections.grant.revoked',
            default => $what,
        };
        Assert::notEmpty(
            array_filter($this->credentials->announced, static fn (string $a): bool => str_starts_with($a, "$type ")),
        );
    }

    /** The connection the owner named so. */
    public static function find(InMemoryCredentials $credentials, string $name): Credential
    {
        foreach ($credentials->all() as $credential) {
            if ($credential->name === $name) {
                return $credential;
            }
        }
        throw new LogicException("No connection named $name");
    }

    private function named(string $name): Credential
    {
        return self::find($this->credentials, $name);
    }

    /** The state on a login page's address. */
    public static function state(string $address): string
    {
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);

        return is_string($query['state'] ?? null) ? $query['state'] : '';
    }

    public static function utc(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
