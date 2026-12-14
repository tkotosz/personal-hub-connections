<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ConnectCredential\ConnectCredential;
use App\Application\ConnectCredential\Data\ConnectStarted;
use App\Application\ConnectCredential\Data\CredentialToConnect;
use App\Domain\ClientMissing;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\parse_url;

/** The steps of the ConnectCredential use case (features/connect_credential.feature). */
final class ConnectCredentialContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner connects :name')]
    public function theOwnerConnects(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(
            ConnectCredential::class,
            new CredentialToConnect(ConnectionsContext::find($this->credentials, $name)->id),
        );
    }

    #[Then('the browser is sent to :address')]
    public function theBrowserIsSentTo(string $address): void
    {
        Assert::startsWith($this->address(), "$address?");
    }

    #[Then('the address has :name :value')]
    public function theAddressHas(string $name, string $value): void
    {
        Assert::same($this->query()[$name] ?? null, $value);
    }

    #[Then('the address carries a state')]
    public function theAddressHasAState(): void
    {
        Assert::same($this->query()['state'] ?? null, 'token-1');
    }

    #[Then('the address carries a code challenge')]
    public function theAddressHasACodeChallenge(): void
    {
        // the challenge of the second random token, the verifier (the first is the state)
        Assert::same(
            $this->query()['code_challenge'] ?? null,
            rtrim(strtr(base64_encode(hash('sha256', 'token-2', true)), '+/', '-_'), '='),
        );
    }

    #[Then('it is refused for the missing client')]
    public function itIsRefusedForTheMissingClient(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ClientMissing::class);
    }

    #[Then('there is no login page')]
    public function thereIsNoLoginPage(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ConnectStarted::class);
        Assert::null($this->lastResult->value->authorizeUrl);
    }

    private function address(): string
    {
        Assert::isInstanceOf($this->lastResult->value, ConnectStarted::class);

        return (string) $this->lastResult->value->authorizeUrl;
    }

    /** @return array<array-key, mixed> */
    private function query(): array
    {
        parse_str((string) parse_url($this->address(), PHP_URL_QUERY), $query);

        return $query;
    }
}
