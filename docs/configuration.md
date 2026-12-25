# Configuration

```bash
php artisan vendor:publish --tag=error-audit-config
```

Everything below is a plain value in `config/error-audit.php`.

## Period and level

```php
'period' => '24 hours',
'minimum_level' => 'warning',
```

`period` is any relative date string. `minimum_level` is the floor — `warning`
includes warnings, errors, critical, alert and emergency.

## Timezone

```php
'timezone' => null,
```

The timezone the report shows its times in, such as `Europe/Berlin`: the period,
the date in the subject, the charts and when an issue was seen. Left `null`, it
is the application's own. Logs and failed jobs are read in the application's
timezone either way, and so are absolute dates given to `--since` and `--until`.

## Detailed issues

```php
'detailed_issues' => 20,
```

This many issues are shown with their message and stack trace, errors before
warnings and the most frequent first. All others follow as one line each. Gmail
cuts a mail off at about 102 KB, so a day with a hundred different errors would
otherwise end in the middle.

## Delivery

```php
'recipients' => ['ops@example.com'],
'from' => ['address' => null, 'name' => null],
'mailer' => null,
```

Recipients are comma-friendly and can also come from a database or any
notifiable — see [Advanced](/advanced#delivery). Leave `mailer` null to use the
application default.

```php
'send_empty_reports' => false,
```

A period without a single error or warning sends no mail. Enable this to
receive an "all clear" report anyway — useful as a heartbeat proving the audit
itself still runs.

## Charts

Mail clients run no JavaScript, so both charts are PNGs drawn with `ext-gd`. No
GD, no charts — the report still goes out.

```php
'chart' => [
    'font_path' => null,
],
```

Buckets follow the period: hourly up to two days, daily beyond. `font_path`
names a TrueType font to use instead of the bundled one.

---

Redaction and what the mail contains are covered in [Privacy](/privacy);
runtime resolvers, custom channels, filtering, queue and the preview route in
[Advanced](/advanced).
