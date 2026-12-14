<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** A clock the tests set and move: it stays at its time until told otherwise. */
final class SettableClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(string $now = '2026-12-14T10:00:00Z')
    {
        $this->now = DateTimeImmutable::createFromInterface(
            new SafeDateTimeImmutable($now),
        )->setTimezone(new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(string $now): void
    {
        $this->now = DateTimeImmutable::createFromInterface(
            new SafeDateTimeImmutable($now),
        )->setTimezone(new DateTimeZone('UTC'));
    }

    public function move(string $by): void
    {
        $this->now = $this->now->modify($by);
    }
}
