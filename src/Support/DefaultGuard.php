<?php

namespace BSPDX\Keystone\Support;

/**
 * Resolves the guard Keystone uses whenever a caller does not name one.
 *
 * @internal
 */
final class DefaultGuard
{
    /**
     * The given guard, else `keystone.guard` when it is a non-empty string,
     * else the application's default auth guard.
     *
     * Read on every call, so a value changed at runtime takes effect.
     */
    public static function resolve(?string $guard = null): string
    {
        if ($guard !== null) {
            return $guard;
        }

        $configured = config('keystone.guard');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return (string) config('auth.defaults.guard', 'web');
    }
}
