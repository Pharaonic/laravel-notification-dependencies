<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Support;

use Illuminate\Support\Facades\Config;

/**
 * Decides whether a purge dispatches the package's events: the `events`
 * option, and the scopes opened by
 * HasDependentNotifications::withoutDependentNotificationEvents().
 *
 * The decision is taken when the purge runs, so a purge made inside a scope
 * stays silent when its transaction commits after the scope ended.
 *
 * @internal
 */
final class EventSwitch
{
    private static int $suppressed = 0;

    /**
     * Run the callback with the package's events suppressed. Scopes nest, and
     * the previous state comes back even when the callback throws.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function suppress(callable $callback): mixed
    {
        self::$suppressed++;

        try {
            return $callback();
        } finally {
            self::$suppressed--;
        }
    }

    public static function enabled(): bool
    {
        return self::$suppressed === 0
            && (bool) Config::get('pharaonic.notification-dependencies.events', true);
    }
}
