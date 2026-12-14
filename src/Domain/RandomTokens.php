<?php

declare(strict_types=1);

namespace App\Domain;

/** Unguessable values: a connect's `state` and PKCE verifier (43 or more URL-safe characters). */
interface RandomTokens
{
    public function token(): string;
}
