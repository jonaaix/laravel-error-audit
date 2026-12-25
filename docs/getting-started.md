# Getting Started

Everything you need to run the package is on this page. The rest is reference.

## Install

```bash
composer require aaix/laravel-error-audit
```

```bash
php artisan vendor:publish --tag=error-audit-config
```

## Configure

One thing is required: where the report goes.

```php
// config/error-audit.php
'recipients' => ['you@example.com'],
```

## Send the first report

```bash
php artisan error-audit:send --sync
```

`--sync` builds the report in the current process instead of dispatching a job.
Add `--dry-run` to build it and print a summary without sending mail.

## Schedule it

There is no built-in schedule — the report is generated on demand, so the timing
is yours:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('error-audit:send')->dailyAt('07:00');
```

Without `--sync` the command dispatches a queued job, so a long run never blocks
the scheduler.
