<?php

use Dennisbusk\DebugNotary\Http\Concerns\AuthorizesDebugNotaryAccess;
use Spatie\Permission\PermissionRegistrar;

require dirname(__DIR__).'/vendor/autoload.php';

if (class_exists(PermissionRegistrar::class)) {
    fwrite(STDOUT, "SKIP: Spatie Permission is installed in this environment.\n");
    exit(0);
}

if (! function_exists('config')) {
    function config($key, $default = null)
    {
        return $default;
    }
}

if (! function_exists('auth')) {
    function auth()
    {
        return new class
        {
            public function user()
            {
                return null;
            }
        };
    }
}

if (! function_exists('abort_unless')) {
    function abort_unless($condition, $code = 403)
    {
        if (! $condition) {
            throw new RuntimeException((string) $code);
        }
    }
}

$subject = new class
{
    use AuthorizesDebugNotaryAccess;

    public function authorize(): void
    {
        $this->authorizeDebugNotaryAccess();
    }
};

try {
    $subject->authorize();
} catch (RuntimeException $exception) {
    if ($exception->getMessage() === '403') {
        fwrite(STDOUT, "PASS: access is denied cleanly without Spatie Permission.\n");
        exit(0);
    }

    throw $exception;
}

throw new RuntimeException('Expected access to be denied with HTTP 403.');
