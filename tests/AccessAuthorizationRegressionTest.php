<?php

use Dennisbusk\DebugNotary\Http\Concerns\AuthorizesDebugNotaryAccess;
use Dennisbusk\DebugNotary\Http\Middleware\InjectNotaryButton;
use Dennisbusk\DebugNotary\Support\DebugNotaryAccess;
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;

final class AccessAuthorizationTestState
{
    public static array $config = [];

    public static ?object $user = null;

    public static ?object $permissionRegistrar = null;

    public static bool $gateAllows = false;

    public static int $gateCalls = 0;

    public static int $viewRenders = 0;

    public static array $failures = [];
}

final class AccessAuthorizationTestUser
{
    public mixed $role = null;

    public ?int $tenant_id = null;

    public function __construct(private bool $hasPlatformAdminRole = false) {}

    public function hasRole(string $role): bool
    {
        return $role === 'platform_admin' && $this->hasPlatformAdminRole;
    }
}

final class AccessAuthorizationTestPermissionRegistrar
{
    public function __construct(private mixed $teamId = null) {}

    public function getPermissionsTeamId(): mixed
    {
        return $this->teamId;
    }

    public function setPermissionsTeamId(mixed $teamId): void
    {
        $this->teamId = $teamId;
    }
}

final class AccessAuthorizationTestGateFacade
{
    public static function allows(string $ability): bool
    {
        AccessAuthorizationTestState::$gateCalls++;

        return AccessAuthorizationTestState::$gateAllows;
    }
}

final class AccessAuthorizationTestRequest
{
    public function __construct(private string $path, private ?string $type = null) {}

    public function getPathInfo(): string
    {
        return $this->path;
    }

    public function ajax(): bool
    {
        return $this->type === 'ajax';
    }

    public function isXmlHttpRequest(): bool
    {
        return $this->ajax();
    }

    public function wantsJson(): bool
    {
        return $this->type === 'json';
    }

    public function hasHeader(string $header): bool
    {
        return $header === 'X-Livewire' && $this->type === 'livewire';
    }
}

final class AccessAuthorizationTestHeaders
{
    public function __construct(private array $headers) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->headers[$key] ?? $default;
    }
}

final class AccessAuthorizationTestResponse
{
    public AccessAuthorizationTestHeaders $headers;

    public function __construct(private string $content, string $contentType = 'text/html')
    {
        $this->headers = new AccessAuthorizationTestHeaders(['Content-Type' => $contentType]);
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): void
    {
        $this->content = $content;
    }
}

class_alias(AccessAuthorizationTestPermissionRegistrar::class, 'Spatie\\Permission\\PermissionRegistrar');
class_alias(AccessAuthorizationTestGateFacade::class, 'Illuminate\\Support\\Facades\\Gate');
class_alias(AccessAuthorizationTestRequest::class, 'Illuminate\\Http\\Request');

if (! function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, AccessAuthorizationTestState::$config)
            ? AccessAuthorizationTestState::$config[$key]
            : $default;
    }
}

if (! function_exists('auth')) {
    function auth(): object
    {
        return new class
        {
            public function user(): ?object
            {
                return AccessAuthorizationTestState::$user;
            }
        };
    }
}

if (! function_exists('app')) {
    function app(mixed $abstract = null): mixed
    {
        if ($abstract === null) {
            return new class
            {
                public function bound(string $abstract): bool
                {
                    return AccessAuthorizationTestState::$permissionRegistrar !== null;
                }
            };
        }

        if ($abstract === 'Spatie\\Permission\\PermissionRegistrar') {
            return AccessAuthorizationTestState::$permissionRegistrar;
        }

        return null;
    }
}

if (! function_exists('abort_unless')) {
    function abort_unless(bool $condition, int $code = 403): void
    {
        if (! $condition) {
            throw new RuntimeException((string) $code);
        }
    }
}

if (! function_exists('view')) {
    function view(string $name): object
    {
        return new class
        {
            public function render(): string
            {
                AccessAuthorizationTestState::$viewRenders++;

                return '<button>Debug Notary</button>';
            }
        };
    }
}

require dirname(__DIR__).'/src/Support/DebugNotaryAccess.php';
require dirname(__DIR__).'/src/Http/Concerns/AuthorizesDebugNotaryAccess.php';
require dirname(__DIR__).'/src/Http/Middleware/InjectNotaryButton.php';

final class AccessAuthorizationTestSubject
{
    use AuthorizesDebugNotaryAccess;

    public function authorize(): void
    {
        $this->authorizeDebugNotaryAccess();
    }
}

function prepareAccessTest(?object $user, array $config = []): void
{
    AccessAuthorizationTestState::$user = $user;
    AccessAuthorizationTestState::$config = array_merge([
        'debug-notary.enabled' => true,
        'debug-notary.allowed_roles' => ['developer', 'support'],
        'debug-notary.access_gate' => null,
        'debug-notary.notary_log' => true,
        'debug-notary.route_prefix' => 'laravel-debug-notary',
    ], $config);
    AccessAuthorizationTestState::$permissionRegistrar = null;
    AccessAuthorizationTestState::$gateAllows = false;
    AccessAuthorizationTestState::$gateCalls = 0;
    AccessAuthorizationTestState::$viewRenders = 0;

}

function expectAccessTest(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function runAccessTest(string $name, Closure $test): void
{
    try {
        $test();
        fwrite(STDOUT, "PASS: {$name}\n");
    } catch (Throwable $exception) {
        AccessAuthorizationTestState::$failures[] = $name;
        fwrite(STDERR, "FAIL: {$name}: {$exception->getMessage()}\n");
    }
}

function runButtonMiddleware(string $path = '/home', ?string $type = null, ?AccessAuthorizationTestResponse $response = null): AccessAuthorizationTestResponse
{
    $request = class_exists(Request::class) && method_exists(Request::class, 'create')
        ? Request::create($path)
        : new Request($path, $type);

    if ($type === 'ajax' && isset($request->headers)) {
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
    }

    if ($type === 'json' && isset($request->headers)) {
        $request->headers->set('Accept', 'application/json');
    }

    if ($type === 'livewire' && isset($request->headers)) {
        $request->headers->set('X-Livewire', 'true');
    }

    $response ??= new AccessAuthorizationTestResponse('<html><body>Page</body></html>');

    return (new InjectNotaryButton)->handle($request, fn () => $response);
}

runAccessTest('allows an exact configured role slug', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user);

    expectAccessTest(DebugNotaryAccess::allows(), 'Expected the configured role slug to be allowed.');
});

runAccessTest('denies a role slug that is not in the allowlist', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'viewer'];
    prepareAccessTest($user);

    expectAccessTest(! DebugNotaryAccess::allows(), 'Expected an unlisted role slug to be denied.');
});

runAccessTest('denies a guest when roles are configured', function () {
    prepareAccessTest(null);

    expectAccessTest(! DebugNotaryAccess::allows(), 'Expected a guest to be denied.');
});

runAccessTest('denies a user whose role has no slug', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['name' => 'developer'];
    prepareAccessTest($user);

    expectAccessTest(! DebugNotaryAccess::allows(), 'Expected a role without a slug to be denied.');
});

runAccessTest('denies everyone when the configured role list is empty', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user, ['debug-notary.allowed_roles' => []]);

    expectAccessTest(! DebugNotaryAccess::allows(), 'Expected an empty allowlist to deny access.');
});

runAccessTest('denies access when the package is disabled', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user, ['debug-notary.enabled' => false]);

    expectAccessTest(! DebugNotaryAccess::allows(), 'Expected enabled=false to deny access.');
});

runAccessTest('requires both the configured role and Gate to allow access', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user, [
        'debug-notary.allowed_roles' => ['developer'],
        'debug-notary.access_gate' => 'view-debug-notary',
    ]);

    expectAccessTest(! DebugNotaryAccess::allows(), 'Expected a denied Gate to block the matching role.');
    expectAccessTest(AccessAuthorizationTestState::$gateCalls === 1, 'Expected the configured Gate to be checked.');

    AccessAuthorizationTestState::$gateAllows = true;
    expectAccessTest(DebugNotaryAccess::allows(), 'Expected the role and Gate together to allow access.');
});

runAccessTest('uses Gate when configured without an explicit role list', function () {
    $user = new AccessAuthorizationTestUser;
    prepareAccessTest($user, [
        'debug-notary.allowed_roles' => null,
        'debug-notary.access_gate' => 'view-debug-notary',
    ]);
    AccessAuthorizationTestState::$gateAllows = true;

    expectAccessTest(DebugNotaryAccess::allows(), 'Expected the configured Gate to grant access.');
});

runAccessTest('preserves default Spatie role and team context behavior', function () {
    $user = new AccessAuthorizationTestUser(true);
    $registrar = new AccessAuthorizationTestPermissionRegistrar('tenant-team');
    prepareAccessTest($user, [
        'debug-notary.allowed_roles' => null,
        'debug-notary.access_gate' => null,
    ]);
    AccessAuthorizationTestState::$permissionRegistrar = $registrar;

    expectAccessTest(class_exists('Spatie\\Permission\\PermissionRegistrar'), 'Expected the test PermissionRegistrar class to be available.');
    expectAccessTest(app()->bound(PermissionRegistrar::class), 'Expected the test PermissionRegistrar to be registered in the container.');
    expectAccessTest(DebugNotaryAccess::allows(), 'Expected the default platform admin to be allowed.');
    expectAccessTest($registrar->getPermissionsTeamId() === 'tenant-team', 'Expected the previous team context to be restored.');

    $user->tenant_id = 42;
    expectAccessTest(! DebugNotaryAccess::allows(), 'Expected a tenant user to be denied by the default access rule.');
    expectAccessTest($registrar->getPermissionsTeamId() === 'tenant-team', 'Expected team context restoration after denial.');
});

runAccessTest('enforces the shared policy through the controller and Livewire trait', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'viewer'];
    prepareAccessTest($user);

    try {
        (new AccessAuthorizationTestSubject)->authorize();
        throw new RuntimeException('Expected the shared authorization trait to deny access.');
    } catch (RuntimeException $exception) {
        expectAccessTest($exception->getMessage() === '403', 'Expected HTTP 403 from the shared authorization trait.');
    }

    $user->role->slug = 'developer';
    (new AccessAuthorizationTestSubject)->authorize();
});

runAccessTest('injects the button into authorized HTML before the body closes', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user);

    $response = runButtonMiddleware();

    expectAccessTest($response->getContent() === '<html><body>Page<button>Debug Notary</button></body></html>', 'Expected the button in the complete HTML response.');
});

runAccessTest('does not inject the button for a disallowed role or after a role change', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user);
    runButtonMiddleware();

    $user->role->slug = 'viewer';
    $response = runButtonMiddleware();

    expectAccessTest($response->getContent() === '<html><body>Page</body></html>', 'Expected the updated role to be denied without stale cached access.');
});

runAccessTest('skips button injection for AJAX, JSON, Livewire, and dashboard requests', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user);

    foreach ([
        ['/home', 'ajax'],
        ['/home', 'json'],
        ['/home', 'livewire'],
        ['/laravel-debug-notary', null],
    ] as [$path, $type]) {
        runButtonMiddleware($path, $type);
    }

    expectAccessTest(AccessAuthorizationTestState::$viewRenders === 0, 'Expected excluded requests not to render or inject the button.');
});

runAccessTest('does not inject the button into non-HTML responses', function () {
    $user = new AccessAuthorizationTestUser;
    $user->role = (object) ['slug' => 'developer'];
    prepareAccessTest($user);

    $response = runButtonMiddleware(response: new AccessAuthorizationTestResponse('{"ok":true}', 'application/json'));

    expectAccessTest($response->getContent() === '{"ok":true}', 'Expected a non-HTML response to remain unchanged.');
    expectAccessTest(AccessAuthorizationTestState::$viewRenders === 0, 'Expected no button view render for non-HTML responses.');
});

if (AccessAuthorizationTestState::$failures !== []) {
    exit(1);
}

fwrite(STDOUT, "All access authorization regression tests passed.\n");
