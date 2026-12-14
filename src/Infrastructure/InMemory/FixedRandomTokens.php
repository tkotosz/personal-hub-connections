<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\RandomTokens;

/** Random tokens the tests can predict: `token-1`, `token-2`, … */
final class FixedRandomTokens implements RandomTokens
{
    private int $given = 0;

    public function token(): string
    {
        return 'token-' . ++$this->given;
    }
}
