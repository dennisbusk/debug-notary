<?php

namespace Dennisbusk\DebugNotary\Support;

use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

class DebugNotaryAccess
{
    public static function allows(): bool
    {
        if (! config('debug-notary.enabled', true)) {
            return false;
        }

        $user = auth()->user();
        $allowedRoles = config('debug-notary.allowed_roles');

        if ($allowedRoles !== null && ! self::hasAllowedRole($user, $allowedRoles)) {
            return false;
        }

        if ($gate = config('debug-notary.access_gate')) {
            return Gate::allows($gate);
        }

        if ($allowedRoles !== null) {
            return true;
        }

        return self::hasDefaultAccess($user);
    }

    private static function hasAllowedRole(mixed $user, mixed $allowedRoles): bool
    {
        if (! is_object($user) || ! is_array($allowedRoles)) {
            return false;
        }

        $role = $user->role ?? null;
        $slug = is_object($role) ? ($role->slug ?? null) : null;

        return is_string($slug) && in_array($slug, $allowedRoles, true);
    }

    private static function hasDefaultAccess(mixed $user): bool
    {
        if (! $user
            || ! class_exists(PermissionRegistrar::class)
            || ! app()->bound(PermissionRegistrar::class)
        ) {
            return false;
        }

        $permissionRegistrar = app(PermissionRegistrar::class);
        $previousTeamId = $permissionRegistrar->getPermissionsTeamId();
        $permissionRegistrar->setPermissionsTeamId(null);

        try {
            return $user->tenant_id === null
                && method_exists($user, 'hasRole')
                && $user->hasRole('platform_admin');
        } finally {
            $permissionRegistrar->setPermissionsTeamId($previousTeamId);
        }
    }
}
