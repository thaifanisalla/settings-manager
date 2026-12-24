<?php

namespace Mrluke\Settings;

use Closure;

/**
 * Resolves which tenant the settings being read or written belong to.
 *
 * No resolver is registered by default, in which case every setting is stored
 * with a null tenant_id and the package behaves exactly as upstream does. A
 * host application opts in by calling resolveUsing() from a service provider.
 *
 * @license MIT
 */
final class TenantContext
{
    private static ?Closure $resolver = null;

    /**
     * Register how the current tenant is found. Pass null to disable scoping.
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * The current tenant's identifier, or null when settings are not scoped.
     */
    public static function current(): ?string
    {
        if (self::$resolver === null) {
            return null;
        }

        $tenant = (self::$resolver)();

        return $tenant === null ? null : (string) $tenant;
    }

    public static function hasResolver(): bool
    {
        return self::$resolver !== null;
    }
}
