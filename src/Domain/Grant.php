<?php

declare(strict_types=1);

namespace App\Domain;

/** An OAuth 2.0 provider's way to a token: the owner's login page, or the client's own id and secret. */
enum Grant: string
{
    case AuthorizationCode = 'authorization_code';
    case ClientCredentials = 'client_credentials';
}
