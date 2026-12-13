# 🐞 Debug Notary

![Debug Notary Demo](https://raw.githubusercontent.com/dennisbusk/debug-notary/main/art/demo.gif)

> **Point-and-click bug reporting:** See how users can annotate screenshots and submit bugs directly from your application.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dennisbusk/debug-notary.svg?style=flat-square)](https://packagist.org/packages/dennisbusk/debug-notary)
[![Total Downloads](https://img.shields.io/packagist/dt/dennisbusk/debug-notary.svg?style=flat-square)](https://packagist.org/packages/dennisbusk/debug-notary)
[![License](https://img.shields.io/packagist/l/dennisbusk/debug-notary.svg?style=flat-square)](https://packagist.org/packages/dennisbusk/debug-notary)

`Debug Notary` is a powerful Laravel package designed to make debugging and user reporting effortless. It automatically captures system logs, tracks JavaScript errors, and provides a visual "Notary" button for users to report bugs with
screenshots, annotations, and browser data directly from your application.

---

### ❓ Why Debug Notary?

While tools like **Laravel Pulse** focus on *Application Performance Monitoring (APM)* (server health, slow queries, CPU usage), **Debug Notary** is a *Bug Reporting & Error Tracking* tool. It bridges the gap between the user's visual
experience and the developer's technical requirements.

 Feature                 | Debug Notary                | Laravel Pulse       |
 -------------------------|-----------------------------|---------------------|
 **User Interaction**    | ✅ Point-and-click reporting | ❌ No manual reports |
 **Visual Context**      | ✅ Annotated Screenshots     | ❌ No visuals        |
 **Frontend Monitoring** | ✅ JS Errors & Console Logs  | ❌ No                |
 **AI Integration**      | ✅ LLM-optimized exports     | ❌ No                |
 **System Metrics**      | ❌ (CPU/RAM/SQL)             | ✅ Yes               |

---

### 🚀 Features

* **Automatic Log Collection:** Listens to Laravel's log events and stores them in your database.
* **JavaScript Error Tracking:** Automatically captures frontend errors (`window.onerror`, `window.onunhandledrejection`) and console errors with full stack traces.
* **Smart De-duplication:** Automatically groups similar errors by normalizing messages (redacting IDs, UUIDs, etc.) before hashing.
* **Visual Notary Button:** A discrete button injected into your application, allowing users to submit bug reports with screenshots (using [marker.js](https://marker.js.com/)), notes, and attachments.
* **Intelligent Dashboard:** A comprehensive Livewire-powered dashboard with dark mode support, trend statistics, status management (Open, In Progress, Resolved), user assignment, and advanced filtering.
* **Customizable List View:** Tailor the bug overview by toggling visibility of specific columns (Type, Status, Severity, User, Role, etc.) via configuration.
* **GDPR Ready:** Built-in "Pixelate" tool for screenshots to blur sensitive data, plus advanced data masking for context logs.
* **Multi-Channel Notifications:** Get alerted via Slack or Email when new unique errors occur, featuring built-in rate limiting and queue support.
* **Screenshot & File Management:** Support for storing screenshots and attachments as files on disk or as Base64 strings.
* **User & Tenant Context:** Automatically associates logs with authenticated users and their roles (compatible with Spatie Permissions).
* **Markdown & LLM Export:** Generate structured reports optimized for GitHub issues or AI analysis with a single click.
* **Auto-Cleanup:** Automatically prunes old logs using Laravel's `Prunable` trait, with configurable retention periods per log type.
* **Localization:** Built-in support for English and Danish.

---

### 📖 Recipes & Best Practices

#### Log Cart Contents during Error

When an error occurs in your checkout flow, it's invaluable to see what was in the user's cart.

```php
use Dennisbusk\DebugNotary\Facades\DebugNotary;

try {
    // Some logic that might fail
} catch (\Exception $e) {
    DebugNotary::error($e->getMessage(), [
        'cart' => $cart->toArray(),
        'checkout_step' => 'payment',
        'coupon_code' => $session->get('coupon')
    ]);
    throw $e;
}
```

#### Attach Debug Logs manually

If you have a log file or a JSON export of the current state, users can attach it directly via the Notary button in the frontend.

#### Capture Auth State

Capture the current user's permissions to see if a bug is related to access rights.

```php
DebugNotary::info('User accessed premium feature', [
    'permissions' => auth()->user()->getAllPermissions()->pluck('name'),
    'active_plan' => $user->plan_id
]);
```

---

### 📋 Requirements

* **PHP:** ^8.2
* **Laravel:** ^10.0, ^11.0, or ^12.0
* **Livewire:** ^3.0 or ^4.0

---

### 📦 Installation

Install the package via composer:

```bash
composer require dennisbusk/debug-notary
```

#### 1. Run Migrations

The package migrations create the tables used for recorded bugs and mute rules:

```bash
php artisan migrate
```

#### 2. Publish Configuration (Optional)

To customize the default settings, publish the configuration file:

```bash
php artisan vendor:publish --tag="debug-notary-config"
```

#### 3. Middleware

The package automatically injects the Notary button via a global middleware. If you've disabled automatic loading or need manual control, add the middleware to your `web` group:

```php
// app/Http/Kernel.php or bootstrap/app.php (Laravel 11+)
'web' => [
    // ...
    \Dennisbusk\DebugNotary\Http\Middleware\InjectNotaryButton::class,
],
```

#### 4. Test Your Setup

Verify that notifications and basic logging are working correctly:

```bash
php artisan debug-notary:test
```

---

### ⚙️ Configuration

The configuration file `config/debug-notary.php` allows you to fine-tune the package:

* `enabled`: Master toggle for the package.
* `route_prefix`: The URL path for the dashboard (default: `laravel-debug-notary`).
* `middleware`: Middleware applied to dashboard and management routes (default: `['web', 'auth']`).
* `debug_level`: Minimum log level to capture (default: `error`).
* `system_log`: Capture standard Laravel logs.
* `notary_log`: Enable/disable the manual reporting button.
* `console_log`: Automatically capture JS console errors.
* `layout`: Custom blade layout for the dashboard (optional).
* `screenshot_storage`: Storage method for screenshots (`file`, `base64`, or `both`).
* `register_routes`: Toggle automatic route registration.
* `access_gate`: Laravel Gate ability that must allow access to the button and dashboard.
* `allowed_roles`: Optional allowlist matched exactly against `user->role->slug`.
* `prune_days`: Number of days to keep logs before auto-deletion (per log type).
* `notifications`: Configure Slack webhooks, Email recipients, and rate limiting.
* `impersonate`: Configuration for the "Log in as user" feature.
* `list_view.columns`: Toggle visibility of specific columns in the bug list view (Type, Status, Severity, User, etc.).
* `masking.fields`: List of fields to redact from logs and context.

#### Access Control

To restrict access to the Debug Notary dashboard and button, define a gate in your `AuthServiceProvider`:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('view-debug-notary', function ($user) {
    return $user->is_admin;
});
```

Then, update your `config/debug-notary.php`:

```php
'access_gate' => 'view-debug-notary',
```

`access_gate` names a Laravel Gate ability; it does not contain a role name. You can instead allow specific role slugs from `user->role->slug`:

```php
'allowed_roles' => ['platform_admin', 'developer'],
```

`allowed_roles => null` keeps the default behavior: the configured Gate is used when present; otherwise, access requires the Spatie `platform_admin` role with no tenant. An explicit role list replaces that default role check, and an empty list denies everyone. If both `allowed_roles` and `access_gate` are set, the user must match a role and pass the Gate. `enabled => false` disables access regardless of either setting. The allowlist can also be supplied as a comma-separated `DEBUG_NOTARY_ALLOWED_ROLES` environment variable.

These settings protect the dashboard, its Livewire actions, and visibility of the Notary button. They do not change the separate manual-reporting or API-key-based synchronization routes.

---

### 🛠 Usage

#### Manual Logging via Facade

Capture specific events manually in your PHP code:

```php
use Dennisbusk\DebugNotary\Facades\DebugNotary;

DebugNotary::warning('User attempted to access a locked resource', [
    'resource_id' => 123
]);
```

#### Dashboard

Access the dashboard at `/laravel-debug-notary`.

The dashboard uses **Tailwind CSS**. If you are using a custom layout, ensure Tailwind is available. The default layout loads Tailwind via CDN for convenience.

#### Mute Rules

Create and manage mute rules from the bug list or a bug's detail page. Each rule matches one criterion, and active rules are combined with **OR**:

* **Message:** match the exact message or a literal, case-sensitive text fragment.
* **User:** match the exact user ID supplied by the package's user-context resolver.
* **File:** match the exact file path, optionally restricted to one line.
* **Role:** match the exact role supplied by the user-context resolver.

To create rules in bulk, select bugs in the list, click **Create mute rule**, and choose the criterion. Bulk rules use exact values from the selection (including the stored line for file rules when available). Empty values and identical active rules are skipped.

For message rules, choose **Wildcard (*)** to match the entire message with `*` standing for zero or more characters, for example `The route * could not be found`. Other characters are literal and matching is case-sensitive.

Mute rules apply to new matching reports before they are stored, counted, notified, or sent to DebugCentral. Active rules also hide matching incidents from the dashboard list without deleting their history. Disabling or deleting a rule restores visibility unless another active rule still matches. The collapsed **Mute rules** panel is below the incident list, and dashboard access control protects rule management.

#### Localization

To customize the text or add new languages, publish the language files:

```bash
php artisan vendor:publish --tag="debug-notary-lang"
```

---

### 🖥 Advanced Route Registration

By default, routes are registered automatically. To manually control route registration (e.g., to apply specific middleware), disable automatic registration in `config/debug-notary.php`:

```php
'register_routes' => false,
```

Then, register them in your `routes/web.php`:

```php
use Dennisbusk\DebugNotary\DebugNotary;

Route::middleware(['auth', 'can:admin'])->group(function () {
    DebugNotary::routes();
});
```

---

### 🧪 Browser Submission Verification

Run the standalone package checks from the package root:

```bash
php tests/BrowserSubmissionRegressionTest.php
php tests/AccessAuthorizationSmokeTest.php
php tests/AccessAuthorizationRegressionTest.php
php tests/BugMuteRuleIntegrationTest.php
```

The browser submission regression executes the component's JavaScript using mocked browser APIs and requires `node` on `PATH`. It makes no HTTP requests and verifies the POST URLs, CSRF headers, payloads, and screenshot success/failure state. These package-level checks do not verify route registration, session/CSRF behavior, or redirects in a consuming Laravel application.

#### Isolated Host Verification Before Release

Run host-level checks in a disposable Laravel application with a temporary database and storage, and fake mail, queues, and outbound HTTP. Verify that invalid multipart input with `Accept: application/json` returns JSON 422 without a `Location` header; a valid screenshot and attachment produce the expected record and stored files; the captured central payload is correct; and CSRF rejection, mute rules, deduplication, and dashboard access remain intact. Confirm that GET never creates a report, but do not assume a fixed GET status because the dashboard has a wildcard detail route. Never use a live service or send real reports, notifications, or central requests as test effects.

This package repository does not include a bootable Laravel host, so those HTTP-level checks are not run here and remain required before release. In the host application, inspect the effective route and middleware with:

```bash
php artisan route:list --name=debug-notary.store -vv
```

Confirm the effective URI includes the configured `debug-notary.route_prefix`, the action accepts POST, and the expected reporting middleware is attached. If route caching is used, diagnose cached routes in the isolated host and refresh them through that application's normal deployment process; do not change production route or proxy configuration as part of this package fix.

#### Redirect and Published View Troubleshooting

If the problem persists, capture an anonymized browser Network trace with the full redirect chain visible. Record each request's URL, method, status, `Location`, final URL, `Accept` and response `Content-Type`, plus whether the initiator is the package's fetch call or direct navigation. Remove cookies, CSRF values, report contents, user data, and other secrets before sharing the trace. `fetch` follows redirects by default; the component rejects a final redirected response and keeps the report available, but a redirect may occur after the server has already stored the POST. Check persistence before retrying so a saved report is not duplicated, and investigate canonical host/scheme redirects or custom middleware if `response.redirected` is true.

Also check for a published component override at `resources/views/vendor/debug-notary/components/notary-button.blade.php`. It can supersede the package view and must receive the same fix or be removed; refresh compiled views through the host application's normal deployment process after changing it. Before release, retain the previous package version and a copy of any published override so both can be restored together if rollback is needed.

### 🔒 Security & GDPR

Debug Notary is built with data protection in mind. For a full overview, please see our [SECURITY.md](SECURITY.md) file.

* **Pixelate/Blur Tool:** Users can manually blur sensitive information on screenshots before submitting.
* **Data Masking:** Sensitive fields (passwords, tokens, etc.) are automatically redacted.
* **Auto-Pruning:** Configurable retention periods ensure you don't keep data longer than necessary.

---

### 📄 License

The MIT License (MIT). Please see [License File](LICENSE) for more information.

---

### 🤝 Contributing

Suggestions for improvements or bug reports? Open an issue or submit a pull request!

---

*Created with ❤️ by [Dennis Busk](https://github.com/dennisbusk)*
