<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * Where a provider sends the browser back after the owner's consent: the admin app's
 * `/connections/callback` page. A setting of connections' own, never taken from a request.
 */
final readonly class CallbackAddress
{
    #[NoThrow]
    public function __construct(public string $url)
    {
    }
}
