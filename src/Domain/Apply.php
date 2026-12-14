<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * How a `fields` provider's values are sent, so a service needs no auth code of its own:
 * `bearer:<field>`, `basic:<user field>,<password field>`, `header:<Name>:<field>` or
 * `query:<name>:<field>`.
 */
final readonly class Apply
{
    /** @param list<string> $fields */
    #[NoThrow]
    private function __construct(public string $how, public string $name, public array $fields)
    {
    }

    /**
     * The rule, or why it is not one (a field it names must be one of `$fields`).
     *
     * @param list<string> $fields
     */
    public static function from(string $rule, array $fields): self|string
    {
        $parts = explode(':', $rule, 3);
        $named = match ($parts[0]) {
            'bearer' => count($parts) === 2 ? ['Authorization', [$parts[1]]] : null,
            'basic' => count($parts) === 2 && count(explode(',', $parts[1])) === 2
                ? ['Authorization', explode(',', $parts[1])]
                : null,
            'header', 'query' => count($parts) === 3 && $parts[1] !== '' ? [$parts[1], [$parts[2]]] : null,
            default => null,
        };
        if ($named === null) {
            return "apply: \"$rule\" is not bearer:<field>, basic:<user>,<password>, "
                . 'header:<Name>:<field> or query:<name>:<field>';
        }
        foreach ($named[1] as $field) {
            if (!in_array($field, $fields, true)) {
                return "apply: \"$field\" is not one of the provider's fields";
            }
        }

        return new self($parts[0], $named[0], $named[1]);
    }

    /**
     * The headers and the query values to send, from the fields' values.
     *
     * @param array<string, string> $values
     * @return array{headers: array<string, string>, query: array<string, string>}
     */
    #[NoThrow]
    public function render(array $values): array
    {
        $first = $values[$this->fields[0]] ?? '';

        return match ($this->how) {
            'bearer' => ['headers' => ['Authorization' => 'Bearer ' . $first], 'query' => []],
            'basic' => ['headers' => ['Authorization' => 'Basic ' . base64_encode(
                $first . ':' . ($values[$this->fields[1] ?? ''] ?? ''),
            )], 'query' => []],
            'header' => ['headers' => [$this->name => $first], 'query' => []],
            default => ['headers' => [], 'query' => [$this->name => $first]],
        };
    }

    #[NoThrow]
    public function asString(): string
    {
        return match ($this->how) {
            'bearer' => "bearer:{$this->fields[0]}",
            'basic' => 'basic:' . implode(',', $this->fields),
            default => "$this->how:$this->name:{$this->fields[0]}",
        };
    }
}
