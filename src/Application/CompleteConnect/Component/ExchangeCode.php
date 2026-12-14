<?php

declare(strict_types=1);

namespace App\Application\CompleteConnect\Component;

use App\Application\Common\Definitions;
use App\Application\CompleteConnect\Data\ConnectToComplete;
use App\Domain\CallbackAddress;
use App\Domain\ClientMissing;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\NotConfirmed;
use App\Domain\OAuthClient;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\Scopes;
use App\Domain\TokenAnswer;
use App\Domain\UnknownCredential;
use App\Domain\UnknownState;
use Psr\Clock\ClockInterface;

/**
 * The waiting connect taken (once), the code exchanged at the provider's token address with
 * the client and the same callback address, the tokens kept. The granted scopes: what the token
 * answer says, else what the callback said, else the ones asked for. The store can be down: that throws.
 */
final readonly class ExchangeCode
{
    public function __construct(
        private Credentials $credentials,
        private Definitions $definitions,
        private OAuthClient $oauth,
        private CallbackAddress $callback,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        ConnectToComplete $command,
    ): Credential|UnknownState|UnknownCredential|NotConfirmed|ClientMissing|ProviderRefused|ProviderUnavailable {
        if ($command->state === '' || $command->code === '' || strlen($command->code) > 4096) {
            return new UnknownState('no state or code');
        }
        $now = $this->clock->now();
        $pending = $this->credentials->takeConnect(hash('sha256', $command->state), $now);
        if ($pending === null) {
            return new UnknownState();
        }
        $credential = $this->credentials->credential($pending->credentialId);
        if ($credential === null) {
            return new UnknownCredential($pending->credentialId);
        }
        $definition = $this->definitions->confirmed($credential->provider);
        if ($definition instanceof NotConfirmed) {
            return $definition;
        }
        $clientId = $this->credentials->provider($credential->provider)?->clientId;
        $secret = $this->credentials->clientSecret($credential->provider);
        if ($clientId === null || $secret === null) {
            return new ClientMissing($credential->provider);
        }
        $answer = $this->oauth->exchangeCode(
            $definition,
            $clientId,
            $secret,
            $command->code,
            $this->callback->url,
            $pending->codeVerifier,
        );
        if (!$answer instanceof TokenAnswer) {
            return $answer;
        }
        $granted = $answer->scopes
            ?? ($command->scope !== null ? Scopes::parse($command->scope) : $credential->scopes);

        return $this->credentials->connect($credential->id, $answer->tokens, $granted, $answer->account, $now);
    }
}
