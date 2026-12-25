<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

use function Safe\parse_url;
use function Safe\preg_match;

/**
 * How to reach a provider, as a service's `connections.yaml` describes it (personal-hub
 * contract/connections.md): checked, with the defaults filled in. Two definitions are the same
 * when their `normalized()` arrays are.
 */
final readonly class ProviderDefinition
{
    /** parameters a provider file may not set: connections sets them, or they would merge grants */
    private const array RESERVED = [
        'include_granted_scopes', 'redirect_uri', 'client_id', 'client_secret', 'state', 'scope',
        'response_type', 'code_challenge', 'code_challenge_method',
    ];

    /**
     * @param array<string, string> $authorizeParams
     * @param list<FieldSpec> $fields
     */
    #[NoThrow]
    private function __construct(
        public string $key,
        public string $name,
        public Kind $kind,
        public ?Grant $grant,
        public ?string $authorizeUrl,
        public ?string $tokenUrl,
        public string $scopeSeparator,
        public ClientAuth $clientAuth,
        public Pkce $pkce,
        public array $authorizeParams,
        public ?string $account,
        public array $fields,
        public bool $expires,
        public ?Apply $apply,
    ) {
    }

    /**
     * The definition, or why it is not one. `$allowHttp`: `http://` addresses allowed (local
     * stand-ins); otherwise they must be `https://`.
     *
     * @param array<array-key, mixed> $raw
     */
    public static function from(string $key, array $raw, bool $allowHttp): self|InvalidDefinition
    {
        $invalid = static fn (string $reason): InvalidDefinition => new InvalidDefinition($key, $reason);
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $key) !== 1) {
            return $invalid('the key is not a-z, 0-9 and -');
        }
        $name = $raw['name'] ?? null;
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 80) {
            return $invalid('name: 1 to 80 characters');
        }
        $kind = Kind::tryFrom(is_string($raw['kind'] ?? null) ? $raw['kind'] : '');
        if ($kind === null) {
            return $invalid('kind: oauth2 or fields');
        }

        return $kind === Kind::OAuth2
            ? self::oauth2($key, $name, $raw, $allowHttp, $invalid)
            : self::fields($key, $name, $raw, $invalid);
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param callable(string): InvalidDefinition $invalid
     */
    private static function oauth2(
        string $key,
        string $name,
        array $raw,
        bool $allowHttp,
        callable $invalid,
    ): self|InvalidDefinition {
        $grant = Grant::tryFrom(is_string($raw['grant'] ?? null) ? $raw['grant'] : 'authorization_code');
        if ($grant === null) {
            return $invalid('grant: authorization_code or client_credentials');
        }
        $tokenUrl = self::url($raw['token_url'] ?? null, $allowHttp);
        if ($tokenUrl === null) {
            return $invalid('token_url: an https:// address');
        }
        $authorizeUrl = null;
        if ($grant === Grant::AuthorizationCode) {
            $authorizeUrl = self::url($raw['authorize_url'] ?? null, $allowHttp);
            if ($authorizeUrl === null) {
                return $invalid('authorize_url: an https:// address');
            }
        }
        $separator = $raw['scope_separator'] ?? ' ';
        if (!is_string($separator) || !in_array($separator, [' ', ',', '+'], true)) {
            return $invalid('scope_separator: " ", "," or "+"');
        }
        $clientAuth = ClientAuth::tryFrom(is_string($raw['client_auth'] ?? null) ? $raw['client_auth'] : 'body');
        if ($clientAuth === null) {
            return $invalid('client_auth: body or basic');
        }
        $pkce = Pkce::from($raw['pkce'] ?? false);
        if ($pkce === null) {
            return $invalid('pkce: true, false or plain');
        }
        $params = $raw['authorize_params'] ?? [];
        if (!is_array($params)) {
            return $invalid('authorize_params: a map of strings');
        }
        $authorizeParams = [];
        foreach ($params as $param => $value) {
            if (!is_string($param) || !is_scalar($value)) {
                return $invalid('authorize_params: a map of strings');
            }
            if (in_array(strtolower($param), self::RESERVED, true)) {
                return $invalid("authorize_params: $param is set by connections, or would merge grants");
            }
            $authorizeParams[$param] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }
        ksort($authorizeParams);
        $account = $raw['account'] ?? null;
        if (
            $account !== null
            && (!is_string($account) || preg_match('/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)*$/', $account) !== 1)
        ) {
            return $invalid('account: a path of names separated by dots');
        }

        return new self(
            $key,
            $name,
            Kind::OAuth2,
            $grant,
            $authorizeUrl,
            $tokenUrl,
            $separator,
            $clientAuth,
            $pkce,
            $authorizeParams,
            $account,
            [],
            false,
            null,
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param callable(string): InvalidDefinition $invalid
     */
    private static function fields(string $key, string $name, array $raw, callable $invalid): self|InvalidDefinition
    {
        $list = $raw['fields'] ?? null;
        if (!is_array($list) || $list === [] || count($list) > 10) {
            return $invalid('fields: 1 to 10 fields');
        }
        $fields = [];
        $names = [];
        foreach ($list as $field) {
            $fieldName = is_array($field) ? ($field['name'] ?? null) : null;
            $label = is_array($field) ? ($field['label'] ?? $fieldName) : null;
            $secret = is_array($field) ? ($field['secret'] ?? true) : null;
            if (
                !is_string($fieldName)
                || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $fieldName) !== 1
                || in_array($fieldName, $names, true)
            ) {
                return $invalid('fields: each has a name of a-z, 0-9 and _, different from the others');
            }
            if (!is_string($label) || trim($label) === '' || mb_strlen($label) > 80 || !is_bool($secret)) {
                return $invalid("fields: $fieldName needs a label of 1 to 80 characters, and secret true or false");
            }
            $fields[] = new FieldSpec($fieldName, $label, $secret);
            $names[] = $fieldName;
        }
        $expires = $raw['expires'] ?? false;
        if (!is_bool($expires)) {
            return $invalid('expires: true or false');
        }
        $rule = $raw['apply'] ?? null;
        $apply = null;
        if ($rule !== null) {
            $apply = is_string($rule) ? Apply::from($rule, $names) : 'apply: a string';
            if (is_string($apply)) {
                return $invalid($apply);
            }
        }

        return new self(
            $key,
            $name,
            Kind::Fields,
            null,
            null,
            null,
            ' ',
            ClientAuth::Body,
            Pkce::None,
            [],
            null,
            $fields,
            $expires,
            $apply,
        );
    }

    private static function url(mixed $value, bool $allowHttp): ?string
    {
        if (!is_string($value) || strlen($value) > 500 || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return $scheme === 'https' || ($allowHttp && $scheme === 'http') ? $value : null;
    }

    /**
     * The definition as plain values, defaults filled in, in a fixed order: what is stored, shown
     * to the owner and compared.
     *
     * @return array<string, mixed>
     */
    #[NoThrow]
    public function normalized(): array
    {
        return $this->kind === Kind::OAuth2
            ? [
                'name' => $this->name,
                'kind' => $this->kind->value,
                'grant' => $this->grant?->value,
                'authorize_url' => $this->authorizeUrl,
                'token_url' => $this->tokenUrl,
                'scope_separator' => $this->scopeSeparator,
                'client_auth' => $this->clientAuth->value,
                'pkce' => $this->pkce->value(),
                'authorize_params' => $this->authorizeParams,
                'account' => $this->account,
            ]
            : [
                'name' => $this->name,
                'kind' => $this->kind->value,
                'fields' => array_map(
                    static fn (FieldSpec $f): array => [
                        'name' => $f->name,
                        'label' => $f->label,
                        'secret' => $f->secret,
                    ],
                    $this->fields,
                ),
                'expires' => $this->expires,
                'apply' => $this->apply?->asString(),
            ];
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->key === $other->key && $this->normalized() === $other->normalized();
    }

    /** @return list<string> the names of the fields marked secret */
    #[NoThrow]
    public function secretFields(): array
    {
        return array_values(array_map(
            static fn (FieldSpec $f): string => $f->name,
            array_filter($this->fields, static fn (FieldSpec $f): bool => $f->secret),
        ));
    }
}
