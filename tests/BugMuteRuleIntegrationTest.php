<?php

use Dennisbusk\DebugNotary\DebugNotary as DebugNotaryService;
use Dennisbusk\DebugNotary\Http\Controllers\DebugNotaryController;
use Dennisbusk\DebugNotary\Http\Livewire\BugBulkActions;
use Dennisbusk\DebugNotary\Http\Livewire\BugMuteRules;
use Dennisbusk\DebugNotary\Listeners\LogMessageListener;
use Dennisbusk\DebugNotary\Models\BugMuteRule;
use Dennisbusk\DebugNotary\Models\RecordedBug;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\DateFactory;
use Illuminate\Support\Arr;

require dirname(__DIR__).'/vendor/autoload.php';

if (! function_exists('app')) {
    function app($abstract = null, array $parameters = []): mixed
    {
        $app = Container::getInstance();

        return $abstract === null ? $app : $app->make($abstract, $parameters);
    }
}

if (! function_exists('config')) {
    function config($key = null, $default = null): mixed
    {
        $config = app('config');

        return $key === null ? $config : $config->get($key, $default);
    }
}

if (! function_exists('request')) {
    function request($key = null, $default = null): mixed
    {
        $request = app('request');

        return $key === null ? $request : $request->input($key, $default);
    }
}

if (! function_exists('now')) {
    function now($timezone = null): mixed
    {
        return app('date')->now($timezone);
    }
}

if (! function_exists('__')) {
    function __($key, $replace = [], $locale = null): string
    {
        if ($key === 'debug-notary::messages.manual_log') {
            return 'Manual Notary Log: '.($replace['note'] ?? '');
        }

        return (string) $key;
    }
}

if (! function_exists('response')) {
    function response(): BugMuteTestResponseFactory
    {
        return new BugMuteTestResponseFactory;
    }
}

if (! function_exists('auth')) {
    function auth(): object
    {
        global $testAuthenticatedUser;

        return new class($testAuthenticatedUser)
        {
            public function __construct(private mixed $user) {}

            public function user(): mixed
            {
                return $this->user;
            }
        };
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

if (! class_exists(\Illuminate\Log\Events\MessageLogged::class)) {
    eval('namespace Illuminate\\Log\\Events; class MessageLogged { public function __construct(public string $level, public string $message, public array $context = []) {} }');
}

if (! class_exists(\Livewire\Component::class, false)) {
    eval('namespace Livewire; abstract class Component {
        public array $errors = [];
        public function resetValidation($key) { unset($this->errors[$key]); }
        public function addError($key, $message) { $this->errors[$key] = $message; }
        public function reset(...$keys) {
            $defaults = (new \\ReflectionClass($this))->getDefaultProperties();
            foreach ($keys as $key) { $this->{$key} = $defaults[$key]; }
        }
        public function emit($event) {}
    }');
}

final class BugMuteTestDebugNotary extends DebugNotaryService
{
    public array $centralPayloads = [];

    public array $notifiedBugs = [];

    public function sendToCentral(array $payload): ?int
    {
        $this->centralPayloads[] = $payload;

        return null;
    }

    public function notifyNewBug(RecordedBug $bug): void
    {
        $this->notifiedBugs[] = $bug;
    }
}

final class BugMuteTestConfig
{
    public function __construct(private array $values) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->values, $key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        Arr::set($this->values, $key, $value);
    }
}

final class BugMuteTestResponse
{
    public function __construct(public array $data) {}
}

final class BugMuteTestResponseFactory
{
    public function json(array $data): BugMuteTestResponse
    {
        return new BugMuteTestResponse($data);
    }
}

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        fwrite(STDOUT, "PASS: {$message}\n");

        return;
    }

    $failures[] = $message;
    fwrite(STDERR, "FAIL: {$message}\n");
};

$app = new Container;
Container::setInstance($app);
Facade::setFacadeApplication($app);
$config = new BugMuteTestConfig([
    'debug-notary' => [
        'enabled' => true,
        'debug_level' => 'debug',
        'system_log' => true,
        'notary_log' => true,
        'normalization_patterns' => [],
        'masking' => ['enabled' => false],
        'notifications' => ['enabled' => false],
        'allowed_roles' => ['support'],
        'central' => [
            'enabled' => false,
            'api_url' => 'https://central.test/logs',
            'api_key' => 'test-key',
            'verify_ssl' => true,
        ],
    ],
]);
$app->instance('config', $config);
$testAuthenticatedUser = (object) ['role' => (object) ['slug' => 'support']];
$app->instance('date', new DateFactory);
$app->instance('request', Request::create('https://application.test/errors'));
$testLogger = new class
{
    public array $errors = [];

    public function error(string $message, array $context = []): void
    {
        $exception = $context['exception'] ?? null;
        $this->errors[] = $message.($exception ? ': '.$exception->getMessage() : '');
    }
};
$app->instance('log', $testLogger);

$capsule = new Capsule;
$capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
$capsule->setAsGlobal();
$capsule->bootEloquent();
$app->instance('db', $capsule->getDatabaseManager());
$app->instance('db.schema', $capsule->getConnection()->getSchemaBuilder());
Request::macro('validate', function (array $rules): array {
    return $this->all();
});

Schema::create('recorded_bugs', function (Blueprint $table) {
    $table->id();
    $table->string('hash')->nullable()->unique();
    $table->string('log_type')->default('system');
    $table->longText('message');
    $table->string('file')->nullable();
    $table->integer('line')->nullable();
    $table->string('url')->nullable();
    $table->string('severity')->default('medium');
    $table->string('status')->default('open');
    $table->integer('count')->default(1);
    $table->json('trend_data')->nullable();
    $table->longText('stack_trace')->nullable();
    $table->json('browser_data')->nullable();
    $table->unsignedBigInteger('user_id')->nullable();
    $table->string('user_role')->nullable();
    $table->string('tenant_id')->nullable();
    $table->unsignedBigInteger('central_id')->nullable();
    $table->timestamp('last_seen_at')->nullable();
    $table->timestamps();
});

$migration = require dirname(__DIR__).'/database/migrations/2026_11_27_000000_create_bug_mute_rules_table.php';
$migration->up();
$assert(Schema::hasTable('bug_mute_rules'), 'the mute-rule migration creates its table');

$createRule = static function (string $type, string $value, ?string $matchMode = null, ?int $line = null): BugMuteRule {
    return BugMuteRule::create([
        'type' => $type,
        'value' => $value,
        'match_mode' => $matchMode,
        'line' => $line,
        'is_active' => true,
    ]);
};
$clearRules = static fn () => BugMuteRule::query()->delete();
$clearBugs = static fn () => RecordedBug::query()->delete();

$muteManager = new BugMuteRules;
$muteManager->boot();
$muteManager->mount('Database connection lost', 17, 'support', 'app/Jobs/Import.php', 42);
$assert($muteManager->value === 'Database connection lost', 'the detail form prefills its message criterion');
$muteManager->type = BugMuteRule::TYPE_USER;
$muteManager->updatedType(BugMuteRule::TYPE_USER);
$assert($muteManager->value === '17', 'the detail form prefills its exact user ID criterion');
$muteManager->type = BugMuteRule::TYPE_FILE;
$muteManager->updatedType(BugMuteRule::TYPE_FILE);
$assert($muteManager->value === 'app/Jobs/Import.php' && $muteManager->line === '42', 'the detail form prefills its file and line criteria');
$muteManager->type = BugMuteRule::TYPE_ROLE;
$muteManager->updatedType(BugMuteRule::TYPE_ROLE);
$assert($muteManager->value === 'support', 'the detail form prefills its exact role criterion');
$testAuthenticatedUser->role->slug = 'viewer';
$authorizationDenied = false;
try {
    $muteManager->deleteRule(1);
} catch (RuntimeException $exception) {
    $authorizationDenied = $exception->getMessage() === '403';
}
$assert($authorizationDenied, 'a Livewire mute-rule action rechecks dashboard access');
$testAuthenticatedUser->role->slug = 'support';

$selectedBug = RecordedBug::create(['message' => 'Import timeout', 'file' => 'Import.php', 'line' => 42, 'user_id' => 17, 'user_role' => 'support', 'status' => 'open']);
$duplicateBug = RecordedBug::create(['message' => 'Import timeout', 'file' => 'Import.php', 'line' => 42, 'user_id' => 17, 'user_role' => 'support', 'status' => 'open']);
RecordedBug::create(['message' => 'Missing context', 'status' => 'open']);
RecordedBug::create(['message' => 'Unselected', 'user_role' => 'admin', 'severity' => 'error']);
$bulk = new BugBulkActions;
$bulk->boot();
$bulk->updateSelection([$selectedBug->id, $duplicateBug->id], false, []);
$bulk->muteType = 'invalid';
$bulk->createMuteRules();
$assert(isset($bulk->errors['muteType']) && BugMuteRule::count() === 0, 'invalid bulk rule types write nothing');
foreach (['message', 'user', 'file', 'role'] as $type) {
    $bulk->updateSelection([$selectedBug->id, $duplicateBug->id], false, []);
    $bulk->openMuteDialog();
    $assert($bulk->showMuteDialog && $bulk->muteType === '', 'bulk dialog requires choosing a type');
    $bulk->muteType = $type;
    $bulk->createMuteRules();
    $assert(! $bulk->showMuteDialog && $bulk->createdMuteRuleCount === 1, 'bulk creation deduplicates '.$type.' rules');
}
$assert(BugMuteRule::matches('Import timeout', null, null, []) && ! BugMuteRule::matches('Import timeout again', null, null, []), 'bulk message matching is exact');
$assert(BugMuteRule::matches('', 'Import.php', 42, []) && ! BugMuteRule::matches('', 'Import.php', 43, []), 'bulk file matching keeps the line');
$assert(BugMuteRule::matches('', null, null, ['user_id' => 17]) && BugMuteRule::matches('', null, null, ['user_role' => 'support']), 'bulk user and role rules match saved context');
$bulk->updateSelection([], true, ['severity' => 'medium']);
$bulk->muteType = 'role';
$bulk->createMuteRules();
$assert($bulk->createdMuteRuleCount === 0 && ! BugMuteRule::matches('', null, null, ['user_role' => 'admin']), 'bulk filtered selection skips empty, duplicate and excluded roles');
$assert(RecordedBug::count() === 4 && $selectedBug->fresh()->count === 1, 'bulk muting preserves recorded bugs');
$clearRules();
$clearBugs();

$wildcard = BugMuteRule::create([
    'type' => BugMuteRule::TYPE_MESSAGE,
    'value' => 'The route * could not be found',
    'match_mode' => 'wildcard',
    'is_active' => true,
]);
$hiddenBug = RecordedBug::create(['message' => 'The route /partners could not be found']);
$visibleBug = RecordedBug::create(['message' => 'The route /partners could not be found yesterday']);
$assert(BugMuteRule::matches($hiddenBug->message, null, null, []), 'wildcard matches the whole message');
$assert(BugMuteRule::matches('The route  could not be found', null, null, []), 'wildcard matches empty text');
$assert(! BugMuteRule::matches('Warning: '.$hiddenBug->message, null, null, []), 'wildcard requires the literal prefix');
$assert(BugMuteRule::excludeMuted(RecordedBug::query())->pluck('id')->all() === [$visibleBug->id], 'active rules hide historical matches before pagination');
$wildcard->update(['is_active' => false]);
$assert(BugMuteRule::excludeMuted(RecordedBug::query())->count() === 2, 'disabling a rule restores visibility without data loss');
$clearRules();
$clearBugs();

$createRule(BugMuteRule::TYPE_MESSAGE, 'Full database timeout', 'exact');
$assert(BugMuteRule::matches('Full database timeout', null, null, []), 'message rules match exact messages');
$assert(! BugMuteRule::matches('Full database timeout after retry', null, null, []), 'exact message rules reject extra text');

$clearRules();
$createRule(BugMuteRule::TYPE_MESSAGE, 'file[0] failed', 'contains');
$assert(BugMuteRule::matches('Request file[0] failed again', null, null, []), 'message contains rules match literal substrings');
$assert(! BugMuteRule::matches('Request file0 failed again', null, null, []), 'message contains rules do not interpret regular expressions');

$clearRules();
$createRule(BugMuteRule::TYPE_USER, '17');
$assert(BugMuteRule::matches('Any error', null, null, ['user_id' => 17]), 'user rules match the exact user ID');
$assert(! BugMuteRule::matches('Any error', null, null, ['user_id' => 170]), 'user rules do not match a neighboring user ID');
$assert(! BugMuteRule::matches('Any error', null, null, []), 'user rules do not match an empty user context');

$clearRules();
$createRule(BugMuteRule::TYPE_FILE, 'app/Jobs/Import.php', null, 42);
$assert(BugMuteRule::matches('Any error', 'app/Jobs/Import.php', 42, []), 'file rules can match one exact line');
$assert(! BugMuteRule::matches('Any error', 'app/Jobs/Import.php', 43, []), 'line-specific file rules reject other lines');
$clearRules();
$createRule(BugMuteRule::TYPE_FILE, 'app/Jobs/Import.php');
$assert(BugMuteRule::matches('Any error', 'app/Jobs/Import.php', 99, []), 'file rules without a line match every line in that file');

$clearRules();
$createRule(BugMuteRule::TYPE_ROLE, 'support');
$assert(BugMuteRule::matches('Any error', null, null, ['user_role' => 'support']), 'role rules match the exact role');
$assert(! BugMuteRule::matches('Any error', null, null, ['user_role' => 'Support']), 'role rules use exact role values');

$clearRules();
$createRule(BugMuteRule::TYPE_USER, '17');
$createRule(BugMuteRule::TYPE_ROLE, 'support');
$assert(BugMuteRule::matches('Any error', null, null, ['user_role' => 'support']), 'separate active rules combine with OR');

$clearRules();
$rule = $createRule(BugMuteRule::TYPE_MESSAGE, 'disabled error', 'exact');
$rule->update(['is_active' => false]);
$assert(! BugMuteRule::matches('disabled error', null, null, []), 'disabled rules do not mute errors');
$rule->update(['is_active' => true]);
$assert(BugMuteRule::matches('disabled error', null, null, []), 're-enabled rules mute matching errors');
$rule->delete();
$assert(! BugMuteRule::matches('disabled error', null, null, []), 'deleted rules no longer mute errors');

$notary = new BugMuteTestDebugNotary;
$app->instance('debug-notary', $notary);
DebugNotaryService::resolveUserContextUsing(fn () => ['user_id' => 17, 'user_role' => 'support']);
$listener = new LogMessageListener;

$clearRules();
$clearBugs();
$notary->centralPayloads = [];
$notary->notifiedBugs = [];
$mutedMessage = 'Muted listener report';
$createRule(BugMuteRule::TYPE_MESSAGE, $mutedMessage, 'exact');
$listener->handle(new \Illuminate\Log\Events\MessageLogged('error', $mutedMessage));
$assert(RecordedBug::count() === 0, 'a muted listener event is not persisted');
$assert($notary->notifiedBugs === [], 'a muted listener event does not notify');
$assert($notary->centralPayloads === [], 'a muted listener event is not sent to DebugCentral');

$clearRules();
$clearBugs();
$notary->centralPayloads = [];
$notary->notifiedBugs = [];
$repeatedMessage = 'Repeated unmuted listener report';
$listener->handle(new \Illuminate\Log\Events\MessageLogged('error', $repeatedMessage));
$listener->handle(new \Illuminate\Log\Events\MessageLogged('error', $repeatedMessage));
$createRule(BugMuteRule::TYPE_MESSAGE, $repeatedMessage, 'exact');
$listener->handle(new \Illuminate\Log\Events\MessageLogged('error', $repeatedMessage));
$assert(RecordedBug::first()->count === 2, 'muting an existing error preserves its historical count');
$assert(count($notary->notifiedBugs) === 1, 'muting an existing error does not send another notification');
$assert(count($notary->centralPayloads) === 1, 'muting an existing error does not send it to DebugCentral again');

$clearRules();
$clearBugs();
$notary->centralPayloads = [];
$reportFile = 'app/Reports/MutedReport.php';
$createRule(BugMuteRule::TYPE_FILE, $reportFile, null, 45);
$notary->report('Muted direct report', [
    'file' => $reportFile,
    'line' => 45,
    'user_context' => ['user_id' => 17, 'user_role' => 'support'],
]);
$assert($testLogger->errors === [], 'the report test does not trigger a hidden internal logging error: '.implode('; ', $testLogger->errors));
$assert(RecordedBug::count() === 0, 'a muted direct report is not persisted');
$assert($notary->centralPayloads === [], 'a muted direct report is not sent to DebugCentral first');

$clearRules();
$clearBugs();
$notary->centralPayloads = [];
$notary->report('Unmuted direct report', [
    'file' => 'app/Reports/UnmutedReport.php',
    'line' => 46,
    'user_context' => ['user_id' => 17, 'user_role' => 'support'],
]);
$reportedBug = RecordedBug::first();
$assert($reportedBug !== null, 'a non-matching direct report is still persisted');
$assert($reportedBug?->file === 'app/Reports/UnmutedReport.php' && $reportedBug?->line === 46, 'a direct report keeps its supplied file and line locally');
$assert($reportedBug?->user_id === 17 && $reportedBug?->user_role === 'support', 'a direct report keeps its supplied user context locally');
$assert(count($notary->centralPayloads) === 1, 'a non-matching direct report is still sent to DebugCentral');

$controller = new DebugNotaryController;
$clearRules();
$clearBugs();
$notary->centralPayloads = [];
$notary->notifiedBugs = [];
$createRule(BugMuteRule::TYPE_USER, '17');
$jsonReport = [
    'log_type' => 'javascript',
    'message' => 'Muted controller report',
    'file' => 'browser',
    'line' => 0,
    'browser_data' => [],
];
$jsonRequest = Request::create(
    'https://application.test/laravel-debug-notary/store',
    'POST',
    [],
    [],
    [],
    ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
    json_encode($jsonReport)
);
$jsonResponse = $controller->storeNotary($jsonRequest);
$assert($jsonResponse->data === ['success' => true], 'a muted JSON report preserves the success response');
$assert(RecordedBug::count() === 0, 'a muted JSON report is not persisted');
$assert($notary->notifiedBugs === [] && $notary->centralPayloads === [], 'a muted JSON report has no notification or central side effect');

DebugNotaryService::resolveUserContextUsing(fn () => ['user_id' => 18, 'user_role' => 'support']);
$unmutedJsonRequest = Request::create(
    'https://application.test/laravel-debug-notary/store',
    'POST',
    [],
    [],
    [],
    ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
    json_encode($jsonReport)
);
$unmutedJsonResponse = $controller->storeNotary($unmutedJsonRequest);
$assert($unmutedJsonResponse->data === ['success' => true], 'a non-matching JSON report preserves the success response');
$assert(RecordedBug::count() === 1, 'a non-matching JSON report is still persisted');
$assert(count($notary->notifiedBugs) === 1 && count($notary->centralPayloads) === 1, 'a non-matching JSON report keeps its notification and central side effects');

$clearRules();
$clearBugs();
$notary->centralPayloads = [];
$notary->notifiedBugs = [];
$testStorage = new class
{
    public array $writes = [];

    public function disk(string $disk): self
    {
        return $this;
    }

    public function put(string $path, mixed $contents): bool
    {
        $this->writes[] = [$path, $contents];

        return true;
    }
};
$app->instance('filesystem', $testStorage);
$config->set('debug-notary.screenshot_storage', 'file');
$createRule(BugMuteRule::TYPE_MESSAGE, 'Manual Notary Log: muted note', 'exact');
$formRequest = Request::create('https://application.test/laravel-debug-notary/store', 'POST', [
    'note' => 'muted note',
    'screenshot' => 'data:image/png;base64,SGVsbG8=',
]);
$formResponse = $controller->storeNotary($formRequest);
$assert($formResponse->data === ['success' => true], 'a muted form report preserves the success response');
$assert(RecordedBug::count() === 0, 'a muted form report is not persisted');
$assert($testStorage->writes === [], 'a muted form report does not write its screenshot');
$assert($notary->notifiedBugs === [] && $notary->centralPayloads === [], 'a muted form report has no notification or central side effect');

$clearRules();
$clearBugs();
$notary->centralPayloads = [];
$createRule(BugMuteRule::TYPE_FILE, 'app/MutedCentral.php', null, 12);
$httpFactory = new HttpFactory;
$centralRequests = 0;
$httpFactory->preventStrayRequests();
$httpFactory->fake([
    'https://central.test/logs' => function () use (&$centralRequests) {
        $centralRequests++;

        return HttpFactory::response(['id' => 321]);
    },
]);
$app->instance(HttpFactory::class, $httpFactory);
$config->set('debug-notary.central.enabled', true);
$centralPayload = [
    'message' => 'Muted central payload',
    'file' => 'app/MutedCentral.php',
    'line' => 12,
    'user_context' => ['user_id' => 17, 'user_role' => 'support'],
];
$centralResult = (new DebugNotaryService)->sendToCentral($centralPayload);
$assert($testLogger->errors === [], 'the central HTTP fake does not trigger an internal error: '.implode('; ', $testLogger->errors));
$assert($centralResult === null, 'a direct muted central payload is declined');
$assert($centralRequests === 0, 'a direct muted central payload makes no HTTP request');
$centralPayload['file'] = 'app/OtherCentral.php';
$centralResult = (new DebugNotaryService)->sendToCentral($centralPayload);
$assert($centralResult === 321, 'a non-matching central payload is still sent');
$assert($centralRequests === 1, 'a non-matching central payload makes one isolated fake request');

$clearRules();
Schema::dropIfExists('bug_mute_rules');
$assert(! BugMuteRule::matches('No rule table', null, null, []), 'missing mute-rule migrations fail open without an exception');
$clearBugs();
$listener->handle(new \Illuminate\Log\Events\MessageLogged('error', 'Recording without mute-rule table'));
$assert(RecordedBug::count() === 1, 'error recording continues when the mute-rule table is absent');

if ($failures !== []) {
    fwrite(STDERR, count($failures)." mute integration assertion(s) failed.\n");
    exit(1);
}

fwrite(STDOUT, "All mute-rule integration assertions passed.\n");