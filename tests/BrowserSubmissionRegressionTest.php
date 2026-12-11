<?php

function expectBrowserSubmission(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$template = file_get_contents(__DIR__.'/../resources/views/components/notary-button.blade.php');
expectBrowserSubmission(is_string($template), 'Could not read the notary button component.');

preg_match('~<script>\s*(function notaryCollector\(\) \{.*?\n    \})\s*</script>~s', $template, $componentMatch);
expectBrowserSubmission(isset($componentMatch[1]), 'Could not extract the notary collector JavaScript.');

$routeExpressionCount = 0;
$component = preg_replace_callback('/\{\{.*?\}\}/s', function (array $matches) use (&$routeExpressionCount): string {
    $expression = $matches[0];

    if (str_contains($expression, "route('debug-notary.store'")) {
        $routeExpressionCount++;
        $isRelativeRoute = preg_match("/route\('debug-notary\.store',\s*\[\],\s*false\)/", $expression) === 1;

        return ($isRelativeRoute ? '' : 'https://canonical.example').'/tenant/laravel-debug-notary/store';
    }

    if (str_contains($expression, 'csrf_token()')) {
        return 'csrf-token-fixture';
    }

    return 'localized fixture text';
}, $componentMatch[1]);

expectBrowserSubmission(is_string($component), 'Could not render the Blade expressions in the JavaScript fixture.');
expectBrowserSubmission($routeExpressionCount === 3, 'Expected exactly three report route expressions in the component.');

$component = preg_replace('/@if\([^\r\n]*\)\s*|@endif\s*/', '', $component);
$script = 'const componentSource = '.json_encode($component, JSON_THROW_ON_ERROR).";\n";
$script .= <<<'JS'
const vm = require('node:vm');
const requests = [];
const revokedUrls = [];
const alerts = [];
let nextResponse = {ok: true};
let nextNetworkError = null;
const assert = (condition, message) => {
    if (!condition) {
        throw new Error(message);
    }
};
const document = {
    querySelector(selector) {
        return selector === 'meta[name="csrf-token"]' ? {content: 'csrf-token-fixture'} : null;
    },
    addEventListener() {},
};
const window = {
    location: {href: 'https://app.example/current-page'},
    innerWidth: 1280,
    innerHeight: 720,
};
window.self = window;
window.top = window;
window.parent = window;

class MockFormData {
    constructor() {
        this.entries = [];
    }

    append(name, value) {
        this.entries.push([name, value]);
    }
}

const sandbox = {
    window,
    document,
    navigator: {userAgent: 'Browser fixture'},
    FormData: MockFormData,
    URL: {revokeObjectURL: (url) => revokedUrls.push(url)},
    fetch: async (url, options) => {
        requests.push({url, options});
        if (nextNetworkError) {
            throw nextNetworkError;
        }
        return nextResponse;
    },
    alert: (message) => alerts.push(message),
    console: {error() {}},
    CustomEvent: class {},
};

(async () => {
    vm.runInNewContext(componentSource + '\nthis.notaryCollector = notaryCollector;', sandbox);
    const collector = sandbox.notaryCollector();

    await collector.reportManual('manual fixture', {
        severity: 'warning',
        file: 'checkout.js',
        line: 7,
        note: 'manual note',
        tags: ['checkout'],
        context: {area: 'payment'},
        user_context: {id: 42},
    });
    await collector.logJsError('TypeError fixture', '/assets/app.js', 8, 3, {stack: 'stack fixture'});

    const createScreenshotCollector = (id) => {
        const screenshotCollector = sandbox.notaryCollector();
        screenshotCollector.isOpen = true;
        screenshotCollector.note = 'screenshot note';
        screenshotCollector.tags = 'ui, regression';
        screenshotCollector.metadata = {
            url: 'https://app.example/current-page',
            userAgent: 'Browser fixture',
            screen: '1280x720',
        };
        screenshotCollector.screenshotFile = {name: `screenshot-${id}.png`};
        screenshotCollector.attachmentFile = {name: `details-${id}.txt`};
        screenshotCollector.screenshotUrl = `blob:${id}`;
        return screenshotCollector;
    };
    const jsonResponse = (payload, contentType = 'application/json') => ({
        ok: true,
        redirected: false,
        headers: {get: (name) => name === 'Content-Type' ? contentType : null},
        json: async () => payload,
    });

    const successCollector = createScreenshotCollector('success');
    nextResponse = jsonResponse({success: true});
    const successRequestIndex = requests.length;
    await successCollector.submitReport();
    const successRequest = requests[successRequestIndex];

    assert(!successCollector.isOpen, 'A confirmed JSON success did not close the modal.');
    assert(!successCollector.isSubmitting, 'Submission state was not reset after success.');
    assert(revokedUrls.filter((url) => url === 'blob:success').length === 1, 'Success did not release its screenshot URL exactly once.');

    const failureScenarios = [
        {name: '422', response: {ok: false, redirected: false, status: 422}},
        {name: '419', response: {ok: false, redirected: false, status: 419}},
        {name: 'redirect', response: {...jsonResponse({success: true}), redirected: true}},
        {
            name: 'html',
            response: {
                ...jsonResponse(null, 'text/html'),
                json: async () => { throw new SyntaxError('HTML response'); },
            },
        },
        {
            name: 'malformed-json',
            response: {
                ...jsonResponse(null),
                json: async () => { throw new SyntaxError('Malformed JSON'); },
            },
        },
        {name: 'false-success', response: jsonResponse({success: false})},
        {name: 'missing-success', response: jsonResponse({message: 'saved'})},
        {name: 'wrong-content-type', response: jsonResponse({success: true}, 'text/html')},
        {name: 'network', error: new Error('Network unavailable')},
    ];

    for (const scenario of failureScenarios) {
        const failureCollector = createScreenshotCollector(scenario.name);
        const originalScreenshotFile = failureCollector.screenshotFile;
        const originalAttachmentFile = failureCollector.attachmentFile;
        const originalScreenshotUrl = failureCollector.screenshotUrl;
        const alertCount = alerts.length;
        const requestIndex = requests.length;
        nextResponse = scenario.response || {ok: false, redirected: false};
        nextNetworkError = scenario.error || null;

        await failureCollector.submitReport();

        const failedRequest = requests[requestIndex];
        const failedFormFields = Object.fromEntries(failedRequest.options.body.entries);
        assert(failureCollector.isOpen, `${scenario.name} incorrectly closed the report modal.`);
        assert(!failureCollector.isSubmitting, `${scenario.name} did not reset submission state.`);
        assert(failureCollector.screenshotUrl === originalScreenshotUrl, `${scenario.name} discarded the screenshot URL.`);
        assert(failureCollector.screenshotFile === originalScreenshotFile, `${scenario.name} discarded the screenshot file.`);
        assert(failureCollector.attachmentFile === originalAttachmentFile, `${scenario.name} discarded the attachment.`);
        assert(!revokedUrls.includes(originalScreenshotUrl), `${scenario.name} released the screenshot URL before success.`);
        assert(alerts.length === alertCount + 1, `${scenario.name} did not display the existing failure alert.`);
        assert(failedFormFields.note === 'screenshot note', `${scenario.name} changed the retryable report note.`);
        assert(failedFormFields.tags === 'ui, regression', `${scenario.name} changed the retryable report tags.`);
        assert(failedFormFields.url === 'https://app.example/current-page', `${scenario.name} changed the retryable report URL.`);
        assert(JSON.parse(failedFormFields.browser_data).screen === '1280x720', `${scenario.name} changed retryable browser metadata.`);
        assert(failedFormFields.screenshot === originalScreenshotFile, `${scenario.name} changed the retryable screenshot payload.`);
        assert(failedFormFields.attachment === originalAttachmentFile, `${scenario.name} changed the retryable attachment payload.`);
    }
    nextNetworkError = null;

    assert(requests.length === 3 + failureScenarios.length, `Expected ${3 + failureScenarios.length} fetch requests, received ${requests.length}.`);
    const expectedUrl = '/tenant/laravel-debug-notary/store';
    for (const [index, request] of requests.entries()) {
        assert(request.url === expectedUrl, `Request ${index + 1} did not use the relative custom-prefix URL: ${request.url}`);
        assert(request.options.method === 'POST', `Request ${index + 1} did not use POST.`);
        assert(request.options.headers['X-CSRF-TOKEN'] === 'csrf-token-fixture', `Request ${index + 1} lost its CSRF header.`);
        if (index >= 2) {
            assert(request.options.headers.Accept === 'application/json', `Screenshot request ${index + 1} lost its JSON Accept header.`);
            assert(!('Content-Type' in request.options.headers), `Screenshot request ${index + 1} set a multipart boundary manually.`);
        }
    }

    const manual = JSON.parse(requests[0].options.body);
    assert(manual.message === 'manual fixture' && manual.log_type === 'manual', 'Manual report payload changed.');
    assert(manual.severity === 'warning' && manual.file === 'checkout.js' && manual.line === 7, 'Manual report metadata changed.');
    assert(manual.note === 'manual note' && manual.tags[0] === 'checkout', 'Manual report note or tags changed.');
    assert(manual.browser_data.area === 'payment' && manual.user_context.id === 42, 'Manual report context changed.');
    assert(requests[0].options.headers.Accept === 'application/json', 'Manual report lost its JSON Accept header.');

    const jsError = JSON.parse(requests[1].options.body);
    assert(jsError.message === 'TypeError fixture' && jsError.log_type === 'javascript', 'JavaScript error payload changed.');
    assert(jsError.file === '/assets/app.js' && jsError.line === 8, 'JavaScript error location changed.');
    assert(jsError.browser_data.column === 3 && jsError.browser_data.stack === 'stack fixture', 'JavaScript error stack metadata changed.');
    assert(requests[1].options.headers.Accept === 'application/json', 'JavaScript report lost its JSON Accept header.');

    const formFields = Object.fromEntries(successRequest.options.body.entries);
    assert(formFields._token === 'csrf-token-fixture', 'Screenshot form lost its CSRF token.');
    assert(formFields.note === 'screenshot note' && formFields.tags === 'ui, regression', 'Screenshot report note or tags changed.');
    assert(formFields.url === 'https://app.example/current-page', 'Screenshot report URL changed.');
    assert(JSON.parse(formFields.browser_data).screen === '1280x720', 'Screenshot browser metadata changed.');
    assert(formFields.screenshot.name === 'screenshot-success.png', 'Screenshot file was not preserved.');
    assert(formFields.attachment.name === 'details-success.txt', 'Attachment file was not preserved.');

    process.stdout.write('Browser submission JavaScript fixture passed.\n');
})().catch((error) => {
    process.stderr.write(`${error.stack || error}\n`);
    process.exitCode = 1;
});
JS;

$process = proc_open('node', [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
], $pipes);

expectBrowserSubmission(is_resource($process), 'Could not start Node.js to execute the browser fixture.');
fwrite($pipes[0], $script);
fclose($pipes[0]);
$output = stream_get_contents($pipes[1]);
fclose($pipes[1]);
$errorOutput = stream_get_contents($pipes[2]);
fclose($pipes[2]);
$exitCode = proc_close($process);

if ($exitCode !== 0) {
    fwrite(STDERR, $errorOutput);
    exit($exitCode);
}

fwrite(STDOUT, $output);
fwrite(STDOUT, "All browser submission regression tests passed.\n");