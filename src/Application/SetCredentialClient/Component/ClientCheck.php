<?php

declare(strict_types=1);

namespace App\Application\SetCredentialClient\Component;

use App\Domain\InvalidClient;

/** A client as typed: its id and secret are 1 to 500 characters each (spaces around left out). */
final readonly class ClientCheck
{
    public static function invalid(string $clientId, string $clientSecret): ?InvalidClient
    {
        foreach (['clientId' => $clientId, 'clientSecret' => $clientSecret] as $field => $value) {
            if (trim($value) === '' || strlen(trim($value)) > 500) {
                return new InvalidClient($field);
            }
        }

        return null;
    }
}
