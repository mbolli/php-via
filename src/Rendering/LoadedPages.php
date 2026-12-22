<?php

declare(strict_types=1);

namespace Mbolli\PhpVia\Rendering;

/**
 * The documents of the pages loaded last whose stream has not connected yet, so that the connect can leave out HTML
 * its tab already shows. Bounded by size: a tab connects within moments, and one that comes later gets everything.
 */
final class LoadedPages {
    private const int MAX_BYTES = 4 * 1024 * 1024;

    /** @var array<string, string> document by context id, oldest first */
    private array $documents = [];

    private int $bytes = 0;

    public function __construct(private int $maxBytes = self::MAX_BYTES) {}

    public function add(string $contextId, string $document): void {
        $this->take($contextId);
        $this->documents[$contextId] = $document;
        $this->bytes += \strlen($document);
        while ($this->bytes > $this->maxBytes) {
            $this->take((string) array_key_first($this->documents));
        }
    }

    public function take(string $contextId): ?string {
        $document = $this->documents[$contextId] ?? null;
        if ($document !== null) {
            $this->bytes -= \strlen($document);
            unset($this->documents[$contextId]);
        }

        return $document;
    }
}
