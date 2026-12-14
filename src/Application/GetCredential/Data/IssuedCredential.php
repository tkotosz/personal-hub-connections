<?php

declare(strict_types=1);

namespace App\Application\GetCredential\Data;

use App\Domain\Kind;
use DateTimeImmutable;

/**
 * What the service gets: an access token (oauth2) or the field values (fields), with how to send
 * them when the provider says (`headers`, `query`), the expiry, the scopes and the account.
 */
final readonly class IssuedCredential
{
    /**
     * @param list<string> $scopes
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     * @param array<string, string> $query
     */
    public function __construct(
        public Kind $kind,
        public ?string $accessToken,
        public ?DateTimeImmutable $expiresAt,
        public array $scopes,
        public ?string $account,
        public array $fields = [],
        public array $headers = [],
        public array $query = [],
    ) {
    }
}
