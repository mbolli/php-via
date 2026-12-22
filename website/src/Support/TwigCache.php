<?php

declare(strict_types=1);

namespace PhpVia\Website\Support;

use Twig\Cache\CacheInterface;
use Twig\Environment;
use Twig\Error\Error;

final class TwigCache {
    /**
     * Compile the templates in $dir whose cached file is missing or older, so that no visitor waits for it.
     *
     * It writes files without loading them: a class loaded before the workers fork would stay until the server
     * restarts, also when its template changes.
     *
     * @return int how many it compiled
     */
    public static function warm(Environment $twig, string $dir): int {
        $cache = $twig->getCache(false);
        if (!$cache instanceof CacheInterface) {
            return 0;
        }

        $compiled = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.twig')) {
                continue;
            }
            $name = str_replace('\\', '/', substr((string) $file, \strlen($dir) + 1));
            $key = $cache->generateKey($name, $twig->getTemplateClass($name));
            $written = $cache->getTimestamp($key);
            if ($written > 0 && $twig->isTemplateFresh($name, $written)) {
                continue;
            }

            try {
                $cache->write($key, $twig->compileSource($twig->getLoader()->getSourceContext($name)));
                ++$compiled;
            } catch (Error $e) {
                // The page that uses it reports the error.
                error_log("Twig template not compiled: {$e->getMessage()}");
            }
        }

        return $compiled;
    }
}
