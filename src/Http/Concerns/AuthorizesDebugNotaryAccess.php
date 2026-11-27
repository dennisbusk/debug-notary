<?php

namespace Dennisbusk\DebugNotary\Http\Concerns;

use Dennisbusk\DebugNotary\Support\DebugNotaryAccess;

trait AuthorizesDebugNotaryAccess
{
    protected function authorizeDebugNotaryAccess(): void
    {
        abort_unless(DebugNotaryAccess::allows(), 403);
    }
}
