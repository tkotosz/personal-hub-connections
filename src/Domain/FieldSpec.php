<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A value the owner types for a `fields` provider: its name, the label shown, whether it is a secret. */
final readonly class FieldSpec
{
    #[NoThrow]
    public function __construct(public string $name, public string $label, public bool $secret)
    {
    }
}
