<?php

namespace Dennisbusk\DebugNotary\Http\Concerns;

use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

trait AuthorizesDebugNotaryAccess
{
    protected function authorizeDebugNotaryAccess(): void
    {
        if ($gate = config('debug-notary.access_gate')) {
            Gate::authorize($gate);

            return;
        }

        $user = auth()->user();
        abort_unless(
            class_exists(PermissionRegistrar::class)
                && app()->bound(PermissionRegistrar::class),
            403,
        );

        $permissionRegistrar = app(PermissionRegistrar::class);
        $previousTeamId = $permissionRegistrar->getPermissionsTeamId();
        $permissionRegistrar->setPermissionsTeamId(null);

        try {
            abort_unless(
                $user
                    && $user->tenant_id === null
                    && method_exists($user, 'hasRole')
                    && $user->hasRole('platform_admin'),
                403,
            );
        } finally {
            $permissionRegistrar->setPermissionsTeamId($previousTeamId);
        }
    }
}
