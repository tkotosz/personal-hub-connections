<?php

declare(strict_types=1);

namespace App\Presentation\Http\Credentials;

use App\Application\GetCredential\Data\CredentialAsked;
use App\Application\GetCredential\Data\IssuedCredential;
use App\Application\GetCredential\GetCredential;
use App\Domain\ClientMissing;
use App\Domain\Failing;
use App\Domain\Kind;
use App\Domain\NotConfirmed;
use App\Domain\NotConnected;
use App\Domain\NotGranted;
use App\Domain\NotNeeded;
use App\Domain\ProviderUnavailable;
use App\Presentation\Http\Callers;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The caller checked (a service's token; the owner is no service), the use case run, its
 * result answered: the credential (200, never cached), or the reason as `{"error": …}` with the
 * contract's status. A store that is down is 503 too.
 */
final readonly class AnswerCredential
{
    public function __construct(private Callers $callers, private Pipelines $pipelines, private Respond $respond)
    {
    }

    /** @param Matched<array{provider: string}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        $service = $this->callers->of($matched->request);
        if ($service === null || $service === Callers::OWNER) {
            return $this->error(401, 'unauthorized')->withHeader('WWW-Authenticate', 'Bearer');
        }
        $result = $this->pipelines->run(
            GetCredential::class,
            new CredentialAsked($service, $matched->params['provider']),
        );

        return match (true) {
            $result instanceof IssuedCredential => $this->respond
                ->json(200, self::body($result))
                ->withHeader('Cache-Control', 'no-store'),
            $result instanceof NotNeeded => $this->error(403, 'not_needed'),
            $result instanceof NotGranted => $this->error(409, 'not_granted'),
            $result instanceof NotConnected => $this->error(409, 'not_connected'),
            $result instanceof Failing => $this->error(409, 'failing'),
            $result instanceof ClientMissing, $result instanceof NotConfirmed => $this->error(
                409,
                'client_missing',
            ),
            $result instanceof ProviderUnavailable => $this->error(503, 'provider_unavailable'),
            $result instanceof BrokenPipe => $this->error(503, 'unavailable'),
        };
    }

    private function error(int $status, string $error): ResponseInterface
    {
        return $this->respond->json($status, ['error' => $error])->withHeader('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private static function body(IssuedCredential $credential): array
    {
        $body = $credential->kind === Kind::OAuth2
            ? [
                'kind' => 'oauth2',
                'accessToken' => $credential->accessToken,
                'expiresAt' => self::time($credential->expiresAt),
                'scopes' => $credential->scopes,
                'account' => $credential->account,
            ]
            : [
                'kind' => 'fields',
                'fields' => (object) $credential->fields,
                'expiresAt' => self::time($credential->expiresAt),
            ];
        if ($credential->headers !== []) {
            $body['headers'] = $credential->headers;
        }
        if ($credential->query !== []) {
            $body['query'] = $credential->query;
        }

        return $body;
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
