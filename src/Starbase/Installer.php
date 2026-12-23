<?php

declare(strict_types=1);

namespace Mbolli\PhpVia\Starbase;

/**
 * Downloads Starbase components into a directory of the app, each as the one-file bundle Starbase serves,
 * with every file checked against the hash in Starbase's catalog. bin/via-starbase is its command line.
 *
 * @internal
 *
 * @phpstan-import-type Component from Lock
 */
final class Installer {
    public const string STARBASE = 'https://starbase.zweiundeins.gmbh';

    private const string SOURCE = 'https://raw.githubusercontent.com/zweiundeins/starbase/';

    /** @var null|array{modules: array<string, string>, requires: array<string, list<string>>, integrity: array<string, string>, ref: ?string} */
    private ?array $catalog = null;

    private Lock $lock;

    /**
     * @param \Closure(string): ?string $fetch the body of a URL, null when it cannot be fetched
     * @param \Closure(string): void    $say   prints a line
     * @param null|string               $from  base URL of the Starbase server, null for the one in the lock file
     */
    public function __construct(private readonly string $dir, private readonly \Closure $fetch, private readonly \Closure $say, ?string $from = null) {
        $lock = is_file($dir . '/' . Lock::FILE) ? Lock::read($dir) : new Lock(self::STARBASE);
        $this->lock = $from === null ? $lock : new Lock(rtrim($from, '/'), $lock->requested, $lock->components);
    }

    /**
     * Install the components and the ones they render. Components that are installed already keep their version.
     *
     * @param list<string> $names 'slider' or 'sb-slider'
     */
    public function add(array $names): void {
        $slugs = array_map(self::slug(...), $names);
        $this->install(array_values(array_unique([...$this->lock->requested, ...$slugs])), $this->lock->components);
    }

    /**
     * Bring every installed component to Starbase's current version.
     */
    public function update(): void {
        $this->install($this->lock->requested, []);
    }

    /**
     * @param list<string> $names 'slider' or 'sb-slider'
     */
    public function remove(array $names): void {
        $slugs = array_map(self::slug(...), $names);
        foreach (array_diff($slugs, $this->lock->requested) as $slug) {
            throw new \RuntimeException(isset($this->lock->components[$slug]) ? "'{$slug}' is installed because another component renders it" : "'{$slug}' is not installed");
        }
        $this->install(array_values(array_diff($this->lock->requested, $slugs)), $this->lock->components);
    }

    /**
     * @param list<string> $known
     */
    public static function suggest(string $name, array $known): string {
        $best = null;
        $distance = 3;
        foreach ($known as $candidate) {
            $d = levenshtein(strtolower($name), strtolower($candidate));
            if ($d < $distance) {
                [$best, $distance] = [$candidate, $d];
            }
        }

        return $best === null ? '' : ", did you mean '{$best}'?";
    }

    /**
     * @param list<string>             $requested
     * @param array<string, Component> $keep      components that stay at their version
     */
    private function install(array $requested, array $keep): void {
        $components = [];
        $downloads = [];
        $queue = $requested;
        while (($slug = array_shift($queue)) !== null) {
            if (isset($components[$slug])) {
                continue;
            }
            $components[$slug] = $keep[$slug] ?? $this->resolve($slug, $downloads);
            array_push($queue, ...$components[$slug]['requires']);
        }

        // Everything is downloaded and checked: only now touch the directory.
        foreach ($downloads as $file => $body) {
            $path = $this->dir . '/' . $file;
            if (!is_dir(\dirname($path)) && !mkdir(\dirname($path), 0o755, true) && !is_dir(\dirname($path))) {
                throw new \RuntimeException('Cannot create ' . \dirname($path));
            }
            if (file_put_contents($path, $body) === false) {
                throw new \RuntimeException("Cannot write {$path}");
            }
        }
        if (!is_dir($this->dir)) {
            return;
        }

        $old = $this->lock->components;
        $this->lock = new Lock($this->lock->from, $requested, $components);
        $this->lock->write($this->dir);

        foreach ($components as $slug => $component) {
            $before = $old[$slug]['version'] ?? null;
            if ($before !== $component['version']) {
                ($this->say)($before === null ? "Installed {$slug}@{$component['version']}" : "Updated {$slug} from {$before} to {$component['version']}");
            }
        }
        foreach ($old as $slug => $component) {
            if (($components[$slug]['version'] ?? null) !== $component['version']) {
                $this->deleteFiles($slug, $component);
                if (!isset($components[$slug])) {
                    ($this->say)("Removed {$slug}");
                }
            }
        }
    }

    /**
     * Download a component's current version.
     *
     * @param array<string, string> $downloads path => body, added to
     *
     * @return Component
     */
    private function resolve(string $slug, array &$downloads): array {
        $catalog = $this->catalog();
        $module = $catalog['modules'][$slug] ?? throw new \RuntimeException("Starbase has no component '{$slug}'" . self::suggest($slug, array_keys($catalog['modules'])));
        $folder = \dirname($module);

        $files = [];
        $queue = [$module];
        while (($file = array_shift($queue)) !== null) {
            if (isset($files[$file])) {
                continue;
            }
            $hash = $catalog['integrity'][$file] ?? null;
            if ($hash === null || !Lock::isSafePath($file)) {
                throw new \RuntimeException("Starbase's catalog has no hash for {$file}");
            }
            $body = $this->get($this->lock->from . '/c/' . $file);
            if ('sha384-' . base64_encode(hash('sha384', $body, true)) !== $hash) {
                throw new \RuntimeException("{$file} does not match its hash in Starbase's catalog, so nothing was installed");
            }
            $files[$file] = $hash;
            $downloads[$file] = $body;

            // The bundle holds all of the component's modules but the ones it loads on first use.
            preg_match_all('/(?:\bfrom|\bimport)\s*\(?\s*["\']\.\/([^"\']+)["\']/', $body, $m);
            foreach ($m[1] as $relative) {
                $queue[] = \dirname($file) . '/' . $relative;
            }
        }

        // The manifest only helps the sb() Twig function, so a component installs without one.
        $manifest = $catalog['ref'] === null ? null : ($this->fetch)(self::SOURCE . $catalog['ref'] . "/components/{$slug}/manifest.json");
        if ($manifest !== null && \is_array(json_decode($manifest, true))) {
            $downloads["{$folder}/manifest.json"] = $manifest;
        } else {
            ($this->say)("No manifest for {$slug}: sb('{$slug}') cannot check its properties");
        }

        return ['version' => substr($folder, \strlen($slug) + 1), 'module' => $module, 'files' => $files, 'requires' => $catalog['requires'][$slug] ?? []];
    }

    /**
     * Starbase's current catalog: bundles, the components each one renders, hashes, and the commit it was built from.
     *
     * @return array{modules: array<string, string>, requires: array<string, list<string>>, integrity: array<string, string>, ref: ?string}
     */
    private function catalog(): array {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        // A component's page names the current snapshot, whose files never change.
        $from = $this->lock->from;
        if (preg_match('#/c/(@[0-9a-f]{12})/importmap\.json|/c/(@[0-9a-f]{12})/autoloader\.js#', $this->get($from . '/components/button'), $m) !== 1) {
            throw new \RuntimeException("Found no component catalog on {$from}");
        }
        $snapshot = $from . '/c/' . ($m[1] !== '' ? $m[1] : $m[2]);

        $autoloader = $this->get($snapshot . '/autoloader.js');
        $modules = $requires = [];
        foreach (self::constant($autoloader, 'modules') as $tag => $path) {
            $path = preg_replace('#^\.\./#', '', (string) $path);
            if (preg_match('#^sb-([a-z][a-z0-9-]*)$#D', (string) $tag, $t) === 1 && str_starts_with((string) $path, $t[1] . '@')) {
                $modules[$t[1]] = (string) $path;
            }
        }
        foreach (self::constant($autoloader, 'requires') as $tag => $tags) {
            $requires[self::slug((string) $tag)] = array_map(self::slug(...), array_values((array) $tags));
        }

        $integrity = [];
        $map = json_decode($this->get($snapshot . '/importmap.json'), true);
        foreach (\is_array($map) ? ($map['integrity'] ?? []) : [] as $url => $hash) {
            $integrity[(string) preg_replace('#^.*?/c/#', '', (string) $url)] = (string) $hash;
        }
        if ($modules === [] || $integrity === []) {
            throw new \RuntimeException("Cannot read the component catalog {$snapshot}");
        }

        // 'ok v0.13.0' on a release, 'ok v0.13.0-9-g0968d8c' between two
        $ref = preg_match('/^ok (?:(v\d+\.\d+\.\d+)|v\S+-g([0-9a-f]{7,40}))$/D', trim(($this->fetch)($from . '/healthz') ?? ''), $r) === 1 ? ($r[2] ?? $r[1]) : null;

        return $this->catalog = ['modules' => $modules, 'requires' => $requires, 'integrity' => $integrity, 'ref' => $ref];
    }

    /**
     * @return array<mixed>
     */
    private static function constant(string $js, string $name): array {
        $value = preg_match('/^const ' . $name . ' = (\{.*\})$/m', $js, $m) === 1 ? json_decode($m[1], true) : null;

        return \is_array($value) ? $value : [];
    }

    private function get(string $url): string {
        return ($this->fetch)($url) ?? throw new \RuntimeException("Cannot fetch {$url}");
    }

    /**
     * Delete the files a version consists of, and its folders once they are empty.
     *
     * @param Component $component
     */
    private function deleteFiles(string $slug, array $component): void {
        $folder = "{$slug}@{$component['version']}";
        $dirs = [];
        foreach ([...array_keys($component['files']), "{$folder}/manifest.json"] as $file) {
            if (is_file("{$this->dir}/{$file}")) {
                unlink("{$this->dir}/{$file}");
            }
            for ($dir = \dirname($file); $dir !== '.'; $dir = \dirname($dir)) {
                $dirs[$dir] = \strlen($dir);
            }
        }
        arsort($dirs);
        foreach (array_keys($dirs) as $dir) {
            $path = "{$this->dir}/{$dir}";
            if (is_dir($path) && scandir($path) === ['.', '..']) {
                rmdir($path);
            }
        }
    }

    private static function slug(string $name): string {
        return str_starts_with($name, 'sb-') ? substr($name, 3) : $name;
    }
}
