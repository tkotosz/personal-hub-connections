<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\GetCredential\Data\CredentialAsked;
use App\Application\GetCredential\Data\IssuedCredential;
use App\Application\GetCredential\GetCredential;
use App\Domain\Failing;
use App\Domain\Kind;
use App\Domain\NotGranted;
use App\Domain\NotNeeded;
use App\Domain\ProviderUnavailable;
use App\Presentation\Http\Credentials\CredentialEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the credential endpoint on requests, a stand-in in place of its use case: the
 * caller read from the token, the command made, each result answered with its status.
 */
final class CredentialEndpointTest extends TestCase
{
    public function testTheServiceGetsItsToken(): void
    {
        $use = StandIn::giving(new IssuedCredential(
            Kind::OAuth2,
            'a1',
            new DateTimeImmutable('2026-12-14T16:00:00Z'),
            ['read'],
            'Alex',
        ));

        $answer = self::send(TestContainer::tokenFor('activities'), $use);

        self::assertEquals(new CredentialAsked('activities', 'strava'), $use->received());
        self::assertSame(200, $answer->getStatusCode());
        self::assertSame('no-store', $answer->getHeaderLine('Cache-Control'));
        self::assertSame([
            'kind' => 'oauth2',
            'accessToken' => 'a1',
            'expiresAt' => '2026-12-14T16:00:00.000Z',
            'scopes' => ['read'],
            'account' => 'Alex',
        ], Responses::json($answer));
    }

    public function testFieldsComeWithTheirHeader(): void
    {
        $answer = self::send(TestContainer::tokenFor('notes'), StandIn::giving(new IssuedCredential(
            Kind::Fields,
            null,
            null,
            [],
            null,
            ['token' => 't0k3n'],
            ['Authorization' => 'Bearer t0k3n'],
        )));

        self::assertSame([
            'kind' => 'fields',
            'fields' => ['token' => 't0k3n'],
            'expiresAt' => null,
            'headers' => ['Authorization' => 'Bearer t0k3n'],
        ], Responses::json($answer));
    }

    /** @return iterable<string, array{object, int, string}> */
    public static function refusals(): iterable
    {
        yield 'not needed' => [new NotNeeded('activities', 'strava'), 403, 'not_needed'];
        yield 'not granted' => [new NotGranted('activities', 'strava'), 409, 'not_granted'];
        yield 'failing' => [new Failing('01a2'), 409, 'failing'];
        yield 'provider down' => [new ProviderUnavailable('503'), 503, 'provider_unavailable'];
    }

    #[DataProvider('refusals')]
    public function testEachRefusalHasItsStatus(object $error, int $status, string $code): void
    {
        $answer = self::send(TestContainer::tokenFor('activities'), StandIn::giving($error));

        self::assertSame($status, $answer->getStatusCode());
        self::assertSame(['error' => $code], Responses::json($answer));
    }

    public function testTheOwnerAndStrangersGetNothing(): void
    {
        $use = StandIn::giving(new NotGranted('owner', 'strava'));

        self::assertSame(401, self::send(TestContainer::tokenFor('owner'), $use)->getStatusCode());
        self::assertSame(401, self::send('activities.forged', $use)->getStatusCode());
    }

    private static function send(string $token, StandIn $use): ResponseInterface
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with(
                [GetCredential::class => $use],
            ),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(CredentialEndpoint::class);
        $answer = $endpoint(Requests::withToken(Requests::get('/connections/strava/credential'), $token));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return Responses::of($answer);
    }
}
