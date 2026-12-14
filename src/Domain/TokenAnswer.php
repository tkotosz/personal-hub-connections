<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * A provider's answer at its token address: the tokens, the scopes it says it granted (null:
 * it did not say), and the account the answer names (the definition's `account` path).
 */
final readonly class TokenAnswer
{
    /** @param list<string>|null $scopes */
    #[NoThrow]
    public function __construct(public OAuthTokens $tokens, public ?array $scopes, public ?string $account)
    {
    }
}
