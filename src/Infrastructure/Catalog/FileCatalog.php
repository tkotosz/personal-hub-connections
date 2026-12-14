<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog;

use App\Domain\Catalog;
use App\Domain\InvalidDefinition;
use App\Domain\Need;
use App\Domain\ProviderDefinition;
use App\Domain\Scopes;
use Safe\Exceptions\SafeExceptionInterface;

use function Safe\file_get_contents;
use function Safe\filemtime;
use function Safe\filesize;
use function Safe\json_decode;

/**
 * The catalog personal-hub's bin/compose-schema writes (`var/connections/catalog.json`, mounted
 * read-only): `{ "providers": { "<key>": { "definedBy": [...], "definition": {...} } },
 * "needs": { "<service>": { "<provider>": { "scopes": [...] } } }, "problems": [...] }`.
 * Read again when the file changes; a missing or broken file is an empty catalog with that
 * problem (connections keeps working from what it stored).
 */
final class FileCatalog implements Catalog
{
    private string $version = '';

    /** @var array<string, ProviderDefinition|InvalidDefinition> */
    private array $providers = [];

    /** @var array<string, list<string>> */
    private array $definedBy = [];

    /** @var list<Need> */
    private array $needs = [];

    /** @var list<string> */
    private array $problems = [];

    public function __construct(private readonly string $path, private readonly bool $allowHttp)
    {
    }

    public function providers(): array
    {
        $this->load();

        return $this->providers;
    }

    public function definedBy(string $provider): array
    {
        $this->load();

        return $this->definedBy[$provider] ?? [];
    }

    public function needs(): array
    {
        $this->load();

        return $this->needs;
    }

    public function problems(): array
    {
        $this->load();

        return $this->problems;
    }

    private function load(): void
    {
        clearstatcache(true, $this->path);
        try {
            $version = is_file($this->path) ? filemtime($this->path) . ':' . filesize($this->path) : 'missing';
        } catch (SafeExceptionInterface) {
            $version = 'missing';
        }
        if ($version === $this->version) {
            return;
        }
        $this->version = $version;
        $this->providers = [];
        $this->definedBy = [];
        $this->needs = [];
        try {
            $data = $version === 'missing' ? null : json_decode(file_get_contents($this->path), true);
        } catch (SafeExceptionInterface) {
            $data = null;
        }
        if (!is_array($data)) {
            $this->problems = [$version === 'missing'
                ? 'the catalog is missing: personal-hub collects it with make compose-schema'
                : 'the catalog is not JSON'];

            return;
        }
        $problems = $data['problems'] ?? [];
        $this->problems = is_array($problems) ? array_values(array_filter($problems, is_string(...))) : [];
        foreach (is_array($data['providers'] ?? null) ? $data['providers'] : [] as $key => $entry) {
            $key = (string) $key;
            $definition = is_array($entry) && is_array($entry['definition'] ?? null) ? $entry['definition'] : [];
            $this->providers[$key] = ProviderDefinition::from($key, $definition, $this->allowHttp);
            $services = is_array($entry) && is_array($entry['definedBy'] ?? null) ? $entry['definedBy'] : [];
            $this->definedBy[$key] = array_values(array_filter($services, is_string(...)));
        }
        foreach (is_array($data['needs'] ?? null) ? $data['needs'] : [] as $service => $uses) {
            foreach (is_array($uses) ? $uses : [] as $provider => $need) {
                $scopes = Scopes::from(is_array($need) && is_array($need['scopes'] ?? null) ? $need['scopes'] : []);
                if (!is_array($scopes)) {
                    $this->problems[] = "$service: the scopes it needs of $provider are not scopes ($scopes->reason)";
                    continue;
                }
                $this->needs[] = new Need((string) $service, (string) $provider, $scopes);
            }
        }
    }
}
