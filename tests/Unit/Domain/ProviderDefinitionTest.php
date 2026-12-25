<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidDefinition;
use App\Domain\ProviderDefinition;
use App\Tests\Application\ConnectionsContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A provider definition's edges: what a service's connections.yaml may and may not say. */
final class ProviderDefinitionTest extends TestCase
{
    public function testDefaultsAreFilledIn(): void
    {
        $definition = ProviderDefinition::from(
            'api',
            [
                'name' => 'API',
                'kind' => 'oauth2',
                'authorize_url' => 'https://a.example/auth',
                'token_url' => 'https://a.example/token',
            ],
            false,
        );

        self::assertInstanceOf(ProviderDefinition::class, $definition);
        self::assertSame([
            'name' => 'API',
            'kind' => 'oauth2',
            'grant' => 'authorization_code',
            'authorize_url' => 'https://a.example/auth',
            'token_url' => 'https://a.example/token',
            'scope_separator' => ' ',
            'client_auth' => 'body',
            'pkce' => false,
            'authorize_params' => [],
            'account' => null,
        ], $definition->normalized());
    }

    public function testTwoDefinitionsAreTheSameWhenTheirValuesAre(): void
    {
        $a = ProviderDefinition::from('strava', ConnectionsContext::strava(), false);
        $b = ProviderDefinition::from('strava', array_reverse(ConnectionsContext::strava(), true), false);
        $c = ProviderDefinition::from(
            'strava',
            ['token_url' => 'https://elsewhere.example/token'] + ConnectionsContext::strava(),
            false,
        );
        self::assertInstanceOf(ProviderDefinition::class, $a);
        self::assertInstanceOf(ProviderDefinition::class, $b);
        self::assertInstanceOf(ProviderDefinition::class, $c);

        self::assertTrue($a->equals($b));
        self::assertFalse($a->equals($c));
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function refused(): iterable
    {
        $strava = ConnectionsContext::strava();
        yield 'an http token address' => [['token_url' => 'http://insecure.example/token'] + $strava, 'token_url'];
        yield 'no authorize address' => [array_diff_key($strava, ['authorize_url' => true]), 'authorize_url'];
        yield 'a parameter that merges grants' => [
            ['authorize_params' => ['include_granted_scopes' => 'true']] + $strava,
            'include_granted_scopes',
        ];
        yield 'its own redirect address' => [
            ['authorize_params' => ['redirect_uri' => 'https://evil.example']] + $strava,
            'redirect_uri',
        ];
        yield 'an unknown PKCE method' => [['pkce' => 'S256'] + $strava, 'pkce'];
        yield 'an unknown kind' => [['kind' => 'magic'] + $strava, 'kind'];
        yield 'no fields' => [['name' => 'Key', 'kind' => 'fields', 'fields' => []], 'fields'];
        yield 'two fields of one name' => [
            ['name' => 'Key', 'kind' => 'fields', 'fields' => [['name' => 'key'], ['name' => 'key']]],
            'fields',
        ];
        yield 'apply naming no field' => [
            ['name' => 'Key', 'kind' => 'fields', 'fields' => [['name' => 'key']], 'apply' => 'bearer:token'],
            'apply',
        ];
        yield 'a malformed apply' => [
            ['name' => 'Key', 'kind' => 'fields', 'fields' => [['name' => 'key']], 'apply' => 'cookie:key'],
            'apply',
        ];
    }

    /** @param array<array-key, mixed> $raw */
    #[DataProvider('refused')]
    public function testADefinitionIsRefused(array $raw, string $because): void
    {
        $definition = ProviderDefinition::from('strava', $raw, false);

        self::assertInstanceOf(InvalidDefinition::class, $definition);
        self::assertStringContainsString($because, $definition->reason);
    }

    public function testHttpIsAllowedForLocalStandIns(): void
    {
        $raw = [
            'token_url' => 'http://stand-in:8080/token',
            'authorize_url' => 'http://stand-in:8080/auth',
        ] + ConnectionsContext::strava();

        self::assertInstanceOf(ProviderDefinition::class, ProviderDefinition::from('strava', $raw, true));
    }

    public function testApplyRendersTheHeaderOrQuery(): void
    {
        $values = ['user' => 'alex', 'key' => 'k3y'];

        self::assertSame(
            ['headers' => ['Authorization' => 'Bearer k3y'], 'query' => []],
            self::fields('bearer:key')->apply?->render($values),
        );
        self::assertSame(
            ['headers' => ['Authorization' => 'Basic ' . base64_encode('alex:k3y')], 'query' => []],
            self::fields('basic:user,key')->apply?->render($values),
        );
        self::assertSame(
            ['headers' => ['X-Api-Key' => 'k3y'], 'query' => []],
            self::fields('header:X-Api-Key:key')->apply?->render($values),
        );
        self::assertSame(
            ['headers' => [], 'query' => ['api_key' => 'k3y']],
            self::fields('query:api_key:key')->apply?->render($values),
        );
        self::assertSame(['key'], self::fields('bearer:key')->secretFields());
    }

    private static function fields(string $apply): ProviderDefinition
    {
        $definition = ProviderDefinition::from('api', [
            'name' => 'API',
            'kind' => 'fields',
            'fields' => [['name' => 'user', 'secret' => false], ['name' => 'key']],
            'apply' => $apply,
        ], false);
        self::assertInstanceOf(ProviderDefinition::class, $definition);

        return $definition;
    }
}
