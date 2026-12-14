<?php

declare(strict_types=1);

namespace App\Domain;

/** Where a connection is: made but never connected (or disconnected), working, or refused by its provider. */
enum CredentialStatus: string
{
    case NotConnected = 'not_connected';
    case Connected = 'connected';
    case Failing = 'failing';
}
