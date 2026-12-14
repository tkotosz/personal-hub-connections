<?php

declare(strict_types=1);

namespace App\Domain;

/** How a provider's credential is had: an OAuth 2.0 token, or values the owner types. */
enum Kind: string
{
    case OAuth2 = 'oauth2';
    case Fields = 'fields';
}
