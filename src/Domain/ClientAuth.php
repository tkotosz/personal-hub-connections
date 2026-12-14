<?php

declare(strict_types=1);

namespace App\Domain;

/** How the client's id and secret go to the token address: in the form body, or as HTTP Basic. */
enum ClientAuth: string
{
    case Body = 'body';
    case Basic = 'basic';
}
