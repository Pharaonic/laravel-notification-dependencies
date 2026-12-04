<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Support;

use Illuminate\Support\Facades\Lang;

/**
 * The package's messages in the current locale, from the
 * notification-dependencies translation namespace, falling back to the
 * package's English file when the line is missing.
 *
 * Messages are looked up when they are thrown, never cached, so a locale
 * switch in a long-running worker takes effect at once.
 *
 * @internal
 */
final class MessageTranslator
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $name = 'notification-dependencies::messages.'.$key;
        $line = Lang::get($name, $replace);

        if (is_string($line) && $line !== $name) {
            return $line;
        }

        return self::fallback($key, $replace);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function fallback(string $key, array $replace): string
    {
        /** @var array<string, string> $lines */
        $lines = require __DIR__.'/../../resources/lang/en/messages.php';
        $line = $lines[$key] ?? $key;

        // Longest first, as Laravel's translator does, so :key never cuts into :keys.
        uksort($replace, static function (string $a, string $b): int {
            return strlen($b) <=> strlen($a);
        });

        foreach ($replace as $name => $value) {
            $line = str_replace(':'.$name, (string) $value, $line);
        }

        return $line;
    }
}
