<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Http;

use App\Presentation\Http\Callers;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;

/** The caller check's edges: the token bin/service-token makes, and what is not one. */
final class CallersTest extends TestCase
{
    public function testAServiceAndTheOwnerAreKnownByTheirTokens(): void
    {
        $callers = new Callers(TestContainer::SECRET);

        self::assertSame(
            'activities',
            $callers->of(Requests::withToken(Requests::get('/'), TestContainer::tokenFor('activities'))),
        );
        self::assertSame(
            'owner',
            $callers->of(Requests::withToken(Requests::get('/'), TestContainer::tokenFor('owner'))),
        );
    }

    public function testAWrongOrMissingTokenIsNobody(): void
    {
        $callers = new Callers(TestContainer::SECRET);
        $forged = 'owner.' . substr(TestContainer::tokenFor('activities'), strlen('activities.'));

        self::assertNull($callers->of(Requests::get('/')));
        self::assertNull($callers->of(Requests::withToken(Requests::get('/'), $forged)));
        self::assertNull($callers->of(Requests::withToken(Requests::get('/'), 'not-a-token')));
        self::assertNull(
            new Callers('')->of(Requests::withToken(Requests::get('/'), TestContainer::tokenFor('owner'))),
        );
    }
}
