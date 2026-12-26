---
name: error-audit-development
description: Set up and customise Laravel Error Audit — daily log audits by email, with the error-audit:send Artisan command, runtime resolvers on the ErrorAudit facade and redaction.
---

# Laravel Error Audit Development

## When to use this skill

Use this skill when working with the `aaix/laravel-error-audit` package — that is, when:

- Code imports or references `Aaix\LaravelErrorAudit\Facades\ErrorAudit`.
- The user asks for a daily/scheduled error report or log audit email.
- The user runs or asks about the `error-audit:send` Artisan command.
- Redaction, recipients or issue filtering for the audit report is being configured.

Do **not** invoke for live error tracking (Sentry, Flare, Telescope) or general log-viewer packages — this package generates an on-demand, batched report; it does not capture exceptions at runtime.

## Package conventions

- Namespace: `Aaix\LaravelErrorAudit`; service provider auto-registers the facade and the command.
- Config file: `config/error-audit.php`, published via `php artisan vendor:publish --tag=error-audit-config`.
- Log channels are **discovered** from the app's `logging.php` — every `single`, `daily` and `stack` channel resolved to its files. Non-file drivers (slack, syslog, …) are skipped automatically. Include/exclude via `channels.include` / `channels.exclude` (`'*'` = all).
- **Failed queue jobs** are included as issues too (channel `failed-jobs`), read from the queue's failed-job table — their exceptions never reach a log file. Best effort: apps without the table or with a non-database failed driver contribute nothing. Opt out via `failed_jobs.enabled`.
- Entries are grouped into issues by fingerprint. A report describes its own period and nothing else: no migrations, no stored history, no outside service.
- Redaction always runs and **cannot be disabled**; a message that ends up mostly masked is hidden.

## Artisan commands

| Command | Purpose |
| --- | --- |
| `error-audit:send` | Generate the report and mail it. Dispatches a queued job by default. |

### Flag cheatsheet

```
error-audit:send
  --since="24 hours"   # start of analysed period (relative or absolute date)
  --until=...          # end of period, defaults to now
  --sync               # build in-process instead of dispatching a job
  --dry-run            # build and print a summary, send no mail
```

## Setup pattern

One thing is required: recipients.

```php
// config/error-audit.php
'recipients' => ['ops@example.com'],
```

Then:

```bash
php artisan error-audit:send --sync --dry-run   # full run, no mail
php artisan error-audit:send --sync  # first real report
```

To show the report's times in another timezone than the application's, set `timezone`, e.g. `'timezone' => 'Europe/Berlin'`. It only affects what the report shows, not how logs are read.

There is no built-in schedule — the application owns the timing:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('error-audit:send')->dailyAt('07:00');
```

Do not add `--sync` to the scheduled call: without it the command dispatches a queued job, so a long run never blocks the scheduler.

## Runtime configuration — the `ErrorAudit` facade

Config files are frozen once cached. When a value lives in a database (settings table), register a resolver in a service provider's `boot()`. Each resolver is asked first and **falls back to config when it returns `null`**.

```php
use Aaix\LaravelErrorAudit\Facades\ErrorAudit;

ErrorAudit::recipientsUsing(fn () => Setting::get('audit_recipients'));
ErrorAudit::periodUsing(fn () => Setting::get('audit_period'));

// Any config key, addressed as in the config file:
ErrorAudit::resolveUsing('detailed_issues', fn () => 25);
```

Named shortcuts: `recipientsUsing`, `senderUsing`, `mailerUsing`, `periodUsing`, `minimumLevelUsing`, `contextLevelUsing`, `redactUsing`, plus `notifiableUsing` / `channelsUsing` for delivery.

### Delivery beyond plain addresses

```php
// Route to notifiables (user, team, collection) instead of config addresses
ErrorAudit::notifiableUsing(fn () => Team::admins()->get());

// Choose notification channels — mail, slack, custom
ErrorAudit::channelsUsing(fn () => ['mail', 'slack']);

// Adjust the mailable just before delivery
ErrorAudit::sending(function ($mail, $report) {
    $mail->subject('[myapp] '.$mail->subject);
});
```

### Filtering issues

`filterIssues` leaves issue groups out of the report; the totals and the chart still count them. Return `false` to discard.

```php
use Aaix\LaravelErrorAudit\Data\IssueGroup;

ErrorAudit::filterIssues(
    fn (IssueGroup $group) => $group->exceptionClass !== \App\Exceptions\KnownFlakyException::class
);
```

Useful `IssueGroup` members: `fingerprint`, `level`, `exceptionClass`, `normalizedMessage`, `count()`, `channels()`, `firstSeen()`, `lastSeen()`.

## Content and redaction

- Each issue shows its masked error message and up to three application frames of its stack trace, led by the line that threw.
- `redaction.context_level` controls what is shown: `class_only` (exception class + counts), `message_only` (+ masked message), `full` (+ stack frames, default).
- Extra project-specific patterns: `redaction.extra_patterns` in config (pattern => replacement) or at runtime via `ErrorAudit::redactUsing()`.
- `detailed_issues` (default `20`) limits how many issues are shown with message and stack trace; the rest follow as one line each, so Gmail does not cut the mail off.
- `minimum_level` (default `warning`) gates what is reported at all; raise to `error` on noisy apps.

## Preview route (local layout tuning)

Opt-in browser route rendering the report exactly as mailed. It is a per-environment switch like `APP_DEBUG` — enable via `ERROR_AUDIT_PREVIEW=true` locally, **keep it off in production** or guard `preview.middleware`.

## Best-practice checklist

- ✅ Run `error-audit:send --sync --dry-run` first in every new project.
- ✅ Schedule `error-audit:send` **without** `--sync`; the queued job keeps the scheduler free.
- ✅ Use `filterIssues()` for known-noisy exceptions.
- ✅ Use runtime resolvers (`ErrorAudit::…Using()`) when values live in a database; keep static values in config.
- ✅ Register resolvers in a service provider's `boot()` method.
- ❌ Don't try to disable redaction — it always runs by design.
- ❌ Don't enable the preview route in production without your own auth middleware.
