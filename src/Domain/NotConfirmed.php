<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/**
 * The provider's definition differs from the one the owner confirmed (or is not one): the stored one is used, or
 * none is stored yet.
 */
final readonly class NotConfirmed implements DomainError
{
    #[NoThrow]
    public function __construct(public string $provider)
    {
    }
}
