<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\ProviderDefinition;
use App\Domain\ProviderRefused;
use App\Domain\ProviderUnavailable;
use App\Domain\TokenAnswer;
use App\Infrastructure\InMemory\SettableClock;
use App\Infrastructure\OAuth\HttpOAuthClient;
use App\Tests\Application\ConnectionsContext;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\json_encode;

/** The token address over HTTP: the form sent, the answer read, refusals told from outages. */
final class HttpOAuthClientTest extends TestCase
{
    public function testTheCodeIsExchangedAndTheAnswerRead(): void
    {
        $requests = [];
        $respond = static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['body'] ?? ''];

            return new MockResponse(json_encode([
                'access_token' => 'a1',
                'refresh_token' => 'r1',
                'expires_in' => 21600,
                'athlete' => ['firstname' => 'Alex'],
            ]));
        };
        $client = new HttpOAuthClient(new MockHttpClient($respond), new SettableClock('2026-12-14T10:00:00Z'));

        $answer = $client->exchangeCode(
            self::strava(),
            'id',
            'secret',
            'code-1',
            'https://admin.example/connections/callback',
            null,
        );

        self::assertInstanceOf(TokenAnswer::class, $answer);
        self::assertSame('a1', $answer->tokens->accessToken);
        self::assertSame('r1', $answer->tokens->refreshToken);
        self::assertSame('2026-12-14T16:00:00', $answer->tokens->expiresAt?->format('Y-m-d\TH:i:s'));
        self::assertSame('Alex', $answer->account);
        self::assertNull($answer->scopes);
        self::assertSame('POST', $requests[0][0]);
        self::assertSame('https://www.strava.com/oauth/token', $requests[0][1]);
        self::assertIsString($requests[0][2]);
        parse_str($requests[0][2], $form);
        self::assertSame([
            'grant_type' => 'authorization_code',
            'code' => 'code-1',
            'redirect_uri' => 'https://admin.example/connections/callback',
            'client_id' => 'id',
            'client_secret' => 'secret',
        ], $form);
    }

    public function testARefusalGivesTheProvidersCodeOnly(): void
    {
        $client = new HttpOAuthClient(new MockHttpClient(new MockResponse(
            json_encode(
                [
                    'message' => 'Bad Request',
                    'errors' => [['resource' => 'RefreshToken', 'field' => 'refresh_token', 'code' => 'invalid']],
                ],
            ),
            ['http_code' => 400],
        )), new SettableClock());

        $answer = $client->refresh(self::strava(), 'id', 'secret', 'r1');

        self::assertEquals(new ProviderRefused('refresh_token invalid (400)'), $answer);
    }

    public function testAServerErrorIsTheProviderUnavailable(): void
    {
        $client = new HttpOAuthClient(
            new MockHttpClient(new MockResponse('down', ['http_code' => 503])),
            new SettableClock(),
        );

        self::assertInstanceOf(ProviderUnavailable::class, $client->refresh(self::strava(), 'id', 'secret', 'r1'));
    }

    public function testNoConnectionIsTheProviderUnavailable(): void
    {
        $client = new HttpOAuthClient(
            new MockHttpClient(new MockResponse('', ['error' => 'no route'])),
            new SettableClock(),
        );

        self::assertInstanceOf(ProviderUnavailable::class, $client->refresh(self::strava(), 'id', 'secret', 'r1'));
    }

    private static function strava(): ProviderDefinition
    {
        $definition = ProviderDefinition::from('strava', ConnectionsContext::strava(), false);
        if (!$definition instanceof ProviderDefinition) {
            throw new LogicException($definition->reason);
        }

        return $definition;
    }
}
