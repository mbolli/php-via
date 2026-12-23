<?php

declare(strict_types=1);

namespace Mbolli\PhpVia\Starbase;

use Mbolli\PhpVia\Rendering\Html;
use Mbolli\PhpVia\Signal;
use Twig\Markup;

/**
 * Writes the tag of a Starbase component, for the sb() Twig function.
 *
 * @internal
 */
final class Element {
    private const array GLOBAL_ATTRIBUTES = [
        'id', 'class', 'style', 'slot', 'part', 'title', 'hidden', 'lang', 'dir', 'role', 'tabindex', 'inert',
        'popover', 'draggable', 'translate', 'autofocus', 'accesskey', 'enterkeyhint', 'inputmode', 'nonce',
    ];

    /** String properties that hold a list, separated by spaces; their manifests say only 'string' */
    private const array SPACE_SEPARATED = ['sb-tree' => ['value', 'expanded'], 'sb-toc' => ['levels']];

    /** @var array<string, true> warnings already given */
    private array $warned = [];

    /**
     * @param array<string, array<string, array{attribute: string, type: string, values: list<mixed>}>> $properties see Lock::properties()
     * @param list<string>                                                                              $installed  tags
     * @param null|\Closure(string): void                                                               $warn       null checks nothing
     */
    public function __construct(private readonly array $properties = [], private readonly array $installed = [], private readonly ?\Closure $warn = null) {}

    /**
     * @param string               $name    'slider' or 'sb-slider'
     * @param array<string, mixed> $props   properties and attributes; a Signal writes its value and binds the property to it
     * @param mixed                $content text, escaped unless it is Markup or Html
     */
    public function html(string $name, array $props = [], mixed $content = null): string {
        $tag = str_starts_with($name, 'sb-') ? $name : 'sb-' . $name;
        if (preg_match('/^sb-[a-z0-9-]+$/D', $tag) !== 1) {
            throw new \InvalidArgumentException("Invalid Starbase component name '{$name}'");
        }
        if ($this->warn !== null && !\in_array($tag, $this->installed, true)) {
            $this->warnOnce("<{$tag}> is not installed: run vendor/bin/via-starbase add " . substr($tag, 3) . Installer::suggest($tag, $this->installed));
        }

        $html = '<' . $tag;
        foreach ($props as $key => $value) {
            $html .= $this->attribute($tag, (string) $key, $value);
        }

        return $html . '>' . self::content($content) . "</{$tag}>";
    }

    private function attribute(string $tag, string $key, mixed $value): string {
        if (preg_match('/^[^\s"\'<>\/=\x00-\x1f]+$/D', $key) !== 1) {
            throw new \InvalidArgumentException("Invalid attribute name '{$key}' for <{$tag}>");
        }

        [$name, $prop] = $this->property($tag, $key);
        $attribute = $prop['attribute'] ?? (self::isPlainAttribute($key) ? $key : self::kebab($key));

        $bind = '';
        if ($value instanceof Signal) {
            $bind = ' ' . $value->bind($name);
            $value = $value->getValue();
        }
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            throw new \InvalidArgumentException("<{$tag}> needs '{$name}' as text: format the date first, such as with 'Y-m-d'");
        }
        if (\is_array($value) && \in_array($name, self::SPACE_SEPARATED[$tag] ?? [], true)) {
            $value = implode(' ', array_map(self::text(...), $value));
        }
        if ($value === 'false' && ($prop['type'] ?? null) === 'boolean') {
            $this->warnOnce("<{$tag}> reads the text 'false' for '{$name}' as true: pass the boolean false");
        }
        if ($prop !== null && $prop['values'] !== [] && $value !== null && !\in_array(self::text($value), array_map(self::text(...), $prop['values']), true)) {
            $this->warnOnce("<{$tag}> takes " . implode(', ', array_map(self::text(...), $prop['values'])) . " for '{$name}', got '" . self::text($value) . "'");
        }

        if ($value === null) {
            return $bind;
        }
        // Of Starbase's own properties only oneOf ones, such as show-value, have a false that has to be written.
        if (\is_bool($value) && !str_starts_with($attribute, 'aria-') && ($prop['type'] ?? null) !== 'oneOf') {
            return ($value ? ' ' . $attribute : '') . $bind;
        }

        return ' ' . $attribute . '="' . htmlspecialchars(self::text($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"' . $bind;
    }

    /**
     * The property a key names, by property or attribute name.
     *
     * @return array{string, null|array{attribute: string, type: string, values: list<mixed>}}
     */
    private function property(string $tag, string $key): array {
        $properties = $this->properties[$tag] ?? null;
        if ($properties === null) {
            return [$key, null];
        }
        if (isset($properties[$key])) {
            return [$key, $properties[$key]];
        }
        foreach ($properties as $name => $prop) {
            if ($prop['attribute'] === $key) {
                return [$name, $prop];
            }
        }
        if (!self::isPlainAttribute($key)) {
            $this->warnOnce("<{$tag}> has no property '{$key}'" . Installer::suggest($key, array_keys($properties)));
        }

        return [$key, null];
    }

    private static function isPlainAttribute(string $key): bool {
        return \in_array($key, self::GLOBAL_ATTRIBUTES, true) || preg_match('/^(?:data-|aria-|on[a-z]+$)/', $key) === 1;
    }

    private static function kebab(string $key): string {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $key));
    }

    private static function text(mixed $value): string {
        return \is_string($value) || $value instanceof \Stringable
            ? (string) $value
            : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function content(mixed $content): string {
        if ($content instanceof Html || $content instanceof Markup) {
            return (string) $content;
        }

        return $content === null ? '' : htmlspecialchars(self::text($content), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function warnOnce(string $message): void {
        if ($this->warn !== null && !isset($this->warned[$message])) {
            $this->warned[$message] = true;
            ($this->warn)($message);
        }
    }
}
