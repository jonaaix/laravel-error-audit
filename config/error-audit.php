<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Enums\ContextLevelEnum;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;

return [

   /*
   |--------------------------------------------------------------------------
   | Recipients
   |--------------------------------------------------------------------------
   |
   | Addresses the audit report is delivered to. List them here, or resolve
   | them at runtime with ErrorAudit::recipientsUsing() when they live in a
   | database rather than in a file.
   |
   */

   'recipients' => [],

   'from' => [
      'address' => null,
      'name' => null,
   ],

   'mailer' => null,

   /*
   |--------------------------------------------------------------------------
   | Analysis Period
   |--------------------------------------------------------------------------
   |
   | How far back a report looks by default, expressed as a relative date
   | string. The report is generated on demand, so the delivery schedule is
   | owned by the application, not by this package.
   |
   */

   'period' => '24 hours',

   'minimum_level' => LogLevelEnum::Warning->value,

   /*
   |--------------------------------------------------------------------------
   | Timezone
   |--------------------------------------------------------------------------
   |
   | The timezone the report shows its times in, such as "Europe/Berlin". Left
   | null, it is the application's own. Logs and failed jobs are read in the
   | application's timezone either way, because that is how they were written.
   |
   */

   'timezone' => null,

   /*
   |--------------------------------------------------------------------------
   | Empty Reports
   |--------------------------------------------------------------------------
   |
   | A period without a single error or warning sends no mail. Enable this to
   | receive an "all clear" report anyway — useful as a heartbeat proving the
   | audit itself still runs.
   |
   */

   'send_empty_reports' => false,

   /*
   |--------------------------------------------------------------------------
   | Detailed Issues
   |--------------------------------------------------------------------------
   |
   | How many issues are shown with their message and stack trace, errors
   | before warnings and the most frequent first. All others follow as one line
   | each, because Gmail cuts a mail off at about 102 KB.
   |
   */

   'detailed_issues' => 20,

   /*
   |--------------------------------------------------------------------------
   | Log Channels
   |--------------------------------------------------------------------------
   |
   | Channels are discovered from the application's logging configuration.
   | Only file based channels are considered; slack, syslog and comparable
   | drivers are ignored. Use "*" to include every discovered channel.
   |
   */

   'channels' => [
      'include' => ['*'],
      'exclude' => [],
   ],

   /*
   |--------------------------------------------------------------------------
   | Failed Jobs
   |--------------------------------------------------------------------------
   |
   | A job that exhausts its retries never reaches a log file — its exception
   | lands in the queue's failed-job store. When enabled, failed jobs from the
   | audited period are included in the report like any other issue, under the
   | "failed-jobs" channel.
   |
   | Strictly best effort: applications without a failed-job table, or with a
   | driver other than database / database-uuids, simply contribute nothing.
   |
   */

   'failed_jobs' => [
      'enabled' => true,
   ],

   /*
   |--------------------------------------------------------------------------
   | Redaction
   |--------------------------------------------------------------------------
   |
   | Error messages travel by mail, so credentials and personal data are masked
   | first. This always runs and cannot be disabled. "context_level" controls
   | how much of an entry reaches the report in the first place:
   |
   |   class_only   - exception class and counts only
   |   message_only - adds the masked message
   |   full         - adds the first application frames of the stack trace
   |
   */

   'redaction' => [
      'context_level' => ContextLevelEnum::Full->value,
      'entropy_threshold' => 24,
      'discard_above_masked_ratio' => 0.5,
      'extra_patterns' => [],
   ],

   /*
   |--------------------------------------------------------------------------
   | Chart
   |--------------------------------------------------------------------------
   |
   | Mail clients run no JavaScript, so errors and warnings over time are drawn
   | straight to a PNG with ext-gd before the report is sent. If GD is
   | unavailable the report simply goes out without a chart rather than failing.
   | Name a TrueType font here to replace the bundled one.
   |
   */

   'chart' => [
      'font_path' => null,
   ],

   /*
   |--------------------------------------------------------------------------
   | Preview Route
   |--------------------------------------------------------------------------
   |
   | Opt in to a browser route that renders the report exactly as it would be
   | mailed. Handy while tuning the layout; keep it off in production, or guard
   | it with your own middleware. This is a genuine per-environment switch — on
   | locally, off in production — so it reads from the environment, like
   | APP_DEBUG.
   |
   */

   'preview' => [
      'enabled' => env('ERROR_AUDIT_PREVIEW', false),
      'path' => 'error-audit/preview',
      'middleware' => ['web'],
   ],

   /*
   |--------------------------------------------------------------------------
   | Queue
   |--------------------------------------------------------------------------
   |
   | Left null, generation runs on the application's default queue connection.
   | Name a connection or queue only to keep the audit off a busy queue.
   |
   */

   'queue' => [
      'connection' => null,
      'queue' => null,
      'timeout' => 1800,
   ],

];
