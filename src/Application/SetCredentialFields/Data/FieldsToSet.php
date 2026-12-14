<?php

declare(strict_types=1);

namespace App\Application\SetCredentialFields\Data;

use DateTimeImmutable;

/**
 * The command: a `fields` connection's values as typed, by field name, and its expiry (when the provider asks for
 * one).
 */
final readonly class FieldsToSet
{
    /** @param array<string, string> $values */
    public function __construct(public string $id, public array $values, public ?DateTimeImmutable $expiresAt)
    {
    }
}
