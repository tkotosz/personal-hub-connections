<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A reminder due: a connection's expiry is `$days` days away or closer, and the owner was not told yet. */
final readonly class Reminder
{
    #[NoThrow]
    public function __construct(
        public string $credentialId,
        public string $name,
        public DateTimeImmutable $expiresAt,
        public int $days,
    ) {
    }
}
