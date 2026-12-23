<?php

declare(strict_types=1);

namespace Mbolli\PhpVia\Starbase;

/**
 * The Starbase components installed in a directory, as bin/via-starbase wrote them to starbase.lock.json.
 *
 * @internal
 *
 * @phpstan-type Component array{version: string, module: string, files: array<string, string>, requires: list<string>}
 */
final readonly class Lock {
    public const string FILE = 'starbase.lock.json';

    /** A component's folder, '<slug>@<version>' */
    public const string FOLDER = '[a-z][a-z0-9-]*@[0-9a-f]{12}';

    /**
     * @param string                   $from       base URL of the Starbase server
     * @param list<string>             $requested  slugs given to `add`; the other components are ones these render
     * @param array<string, Component> $components by slug; module and files are relative to the directory
     */
    public function __construct(public string $from, public array $requested = [], public array $components = []) {}

    /**
     * @throws \InvalidArgumentException when the directory has no lock file, or one that is not valid
     */
    public static function read(string $dir): self {
        $path = $dir . '/' . self::FILE;
        if (!is_file($path)) {
            throw new \InvalidArgumentException("No Starbase components in '{$dir}': {$path} does not exist. Install some with vendor/bin/via-starbase add <component> --dir <directory>");
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!\is_array($data) || !\is_string($data['from'] ?? null) || !\is_array($data['requested'] ?? null) || !\is_array($data['components'] ?? null)) {
            throw new \InvalidArgumentException("{$path} is not a valid lock file of via-starbase");
        }

        $components = [];
        foreach ($data['components'] as $slug => $component) {
            $version = \is_array($component) ? ($component['version'] ?? null) : null;
            $module = $component['module'] ?? null;
            $files = [];
            foreach ((array) ($component['files'] ?? []) as $file => $hash) {
                if (!\is_string($hash) || !self::isSafePath((string) $file)) {
                    throw new \InvalidArgumentException("{$path} is not a valid lock file of via-starbase: unexpected file '{$file}'");
                }
                $files[(string) $file] = $hash;
            }
            if (!\is_string($version) || !\is_string($module) || !isset($files[$module]) || !str_starts_with($module, "{$slug}@{$version}/")) {
                throw new \InvalidArgumentException("{$path} is not a valid lock file of via-starbase: component '{$slug}' is incomplete");
            }
            $components[(string) $slug] = [
                'version' => $version,
                'module' => $module,
                'files' => $files,
                'requires' => array_values(array_filter((array) ($component['requires'] ?? []), is_string(...))),
            ];
        }

        return new self($data['from'], array_values(array_filter($data['requested'], is_string(...))), $components);
    }

    public function write(string $dir): void {
        $components = $this->components;
        ksort($components);
        $requested = $this->requested;
        sort($requested);
        $json = json_encode(
            ['from' => $this->from, 'requested' => $requested, 'components' => $components === [] ? new \stdClass() : $components],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
        if (file_put_contents($dir . '/' . self::FILE, $json . "\n") === false) {
            throw new \RuntimeException("Cannot write {$dir}/" . self::FILE);
        }
    }

    /**
     * Each component's Rocket manifest by tag, for those that have one.
     *
     * @return array<string, array<string, array{attribute: string, type: string, values: list<mixed>}>> tag => property => what Element reads
     */
    public function properties(string $dir): array {
        $properties = [];
        foreach ($this->components as $slug => $component) {
            $path = $dir . '/' . $slug . '@' . $component['version'] . '/manifest.json';
            $manifest = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            if (!\is_array($manifest) || !\is_array($manifest['props'] ?? null)) {
                continue;
            }
            $properties['sb-' . $slug] = [];
            foreach ($manifest['props'] as $prop) {
                $properties['sb-' . $slug][$prop['name']] = [
                    'attribute' => $prop['attribute'] ?? $prop['name'],
                    'type' => $prop['type'] ?? 'string',
                    'values' => $prop['values'] ?? [],
                ];
            }
        }

        return $properties;
    }

    /**
     * Whether $path is a file inside a component's folder.
     */
    public static function isSafePath(string $path): bool {
        return preg_match('#^' . self::FOLDER . '(?:/[A-Za-z0-9_-][A-Za-z0-9._-]*)+$#D', $path) === 1;
    }
}
