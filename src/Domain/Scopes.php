<?php

declare(strict_types=1);

namespace App\Domain;

use function Safe\preg_match;
use function Safe\preg_split;

/** Scope lists: checked as given, and read from a provider's answer by its separator. */
final readonly class Scopes
{
    /**
     * The scopes, without repeats, in their order; or why they are not scopes.
     *
     * @param array<array-key, mixed> $scopes
     * @return list<string>|InvalidScopes
     */
    public static function from(array $scopes): array|InvalidScopes
    {
        if (count($scopes) > 50) {
            return new InvalidScopes('at most 50 scopes');
        }
        $list = [];
        foreach ($scopes as $scope) {
            if (!is_string($scope) || preg_match('/^[\x21-\x7E]{1,200}$/', $scope) !== 1) {
                return new InvalidScopes('each scope is 1 to 200 characters, without spaces');
            }
            if (!in_array($scope, $list, true)) {
                $list[] = $scope;
            }
        }

        return $list;
    }

    /**
     * A provider's scope text (`read,activity:read_all`, `a b`) as a list: split on spaces,
     * commas and pluses, whichever the provider uses.
     *
     * @return list<string>
     */
    public static function parse(string $text): array
    {
        return array_values(array_unique(array_filter(
            preg_split('/[\s,+]+/', $text),
            static fn (string $scope): bool => $scope !== '',
        )));
    }
}
