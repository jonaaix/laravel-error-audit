<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Analysis\CollectedLogs;
use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Data\IssueGroup;
use Aaix\LaravelErrorAudit\Data\LogEntry;
use Aaix\LaravelErrorAudit\Data\TimelineBucket;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Aaix\LaravelErrorAudit\Mail\ErrorAuditMail;
use Illuminate\Support\Carbon;

/**
 * Renders demo.html in the project root — a browsable preview of the report
 * email with every visual state on display. Running the suite keeps it
 * current, so the committed file never drifts from the templates.
 */
it('renders the demo report to demo.html', function (): void {
   config()->set('error-audit.detailed_issues', 5);

   $start = Carbon::parse('2026-07-22 07:00:00');
   $timeline = array_map(function (int $hour) use ($start): TimelineBucket {
      $moment = $start->copy()->addHours($hour);

      return new TimelineBucket($moment->format('Y-m-d H'), $moment, $moment->format('H'));
   }, range(0, 23));

   $issue = function (string $class, string $channel, array $counts, string $last, string $message, array $frames, LogLevelEnum $level = LogLevelEnum::Error) use ($timeline): AuditedIssue {
      $group = new IssueGroup($class, $level, $class, $message);
      $lastSeen = Carbon::parse($last);

      foreach ($counts as $hour => $count) {
         for ($occurrence = 0; $occurrence < $count; $occurrence++) {
            $moment = $timeline[$hour]->startsAt;

            $group->add(new LogEntry(
               loggedAt: $moment->isSameHour($lastSeen) ? $lastSeen : $moment,
               level: $level,
               channel: $channel,
               environment: 'production',
               message: $message,
               exceptionClass: $class,
               stackFrames: $frames,
            ));
            $timeline[$hour]->add($group);
         }
      }

      return new AuditedIssue($group, $class, $message, $frames);
   };

   $issues = [
      $issue('QueryException', 'daily', [20 => 9, 21 => 10, 22 => 5], '2026-07-23 05:41', "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'acme.reconciliations' doesn't exist", ['app/Services/Reconciliation/BatchWriter.php:88', 'app/Jobs/ReconcileOrdersJob.php:41', 'app/Console/ReconcileCmd.php:27']),
      $issue('RuntimeException', 'failed-jobs', [20 => 5, 21 => 6, 22 => 3], '2026-07-23 05:12', 'ERP rejected the order for {email}: field "vat_ref" is required', ['app/Services/Erp/OrderSync.php:132', 'app/Jobs/SyncOrderJob.php:58']),
      $issue('PaymentDeclined', 'daily', [2 => 1, 4 => 2, 5 => 1, 7 => 1, 9 => 3], '2026-07-22 16:20', 'Provider declined card {card-number} with code 51', ['app/Services/Payment/Checkout.php:214', 'app/Http/Controllers/PaymentController.php:63']),
      $issue('UpstreamTimeout', 'nginx', [2, 2, 3, 4, 5, 6, 5, 4, 3, 5, 4, 3, 2, 2, 2, 1, 1, 1, 1, 1, 2, 2, 1, 1], '2026-07-23 06:51', 'Image resizer did not respond within 5 seconds', ['app/Services/Media/Resizer.php:51'], LogLevelEnum::Warning),
      $issue('ErrorException', 'daily', [1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => 1, 7 => 1, 8 => 1, 9 => 1, 10 => 1, 11 => 1, 12 => 1, 19 => 1, 20 => 1, 21 => 2, 22 => 2, 23 => 1], '2026-07-23 06:40', 'Implicitly marking parameter $options as nullable is deprecated', ['app/Support/LegacyImport.php:18'], LogLevelEnum::Warning),
      $issue('ExportTimeout', 'failed-jobs', [22 => 1, 23 => 1], '2026-07-23 06:32', 'Export stopped after 300 seconds at row 48,210', ['app/Exports/StockExport.php:97']),
      $issue('ModelNotFoundException', 'daily', [23 => 1], '2026-07-23 06:02', 'No query results for model [App\Models\Order]', ['app/Http/Controllers/OrderController.php:44']),
      $issue('ConnectionException', 'daily', [23 => 1], '2026-07-23 06:10', 'cURL error 28: Operation timed out', ['app/Services/Erp/Client.php:61'], LogLevelEnum::Warning),
   ];

   $groups = array_map(fn (AuditedIssue $issue): IssueGroup => $issue->group, $issues);
   $errorCount = array_sum(array_map(fn (TimelineBucket $bucket): int => $bucket->errors, $timeline));
   $warningCount = array_sum(array_map(fn (TimelineBucket $bucket): int => $bucket->warnings, $timeline));
   $channels = ['daily', 'nginx', 'failed-jobs'];
   $collected = new CollectedLogs($groups, $timeline, $channels, $errorCount, $warningCount);

   $html = (new ErrorAuditMail(new AuditReport(
      applicationName: 'Acme IMS',
      periodStart: $start,
      periodEnd: Carbon::parse('2026-07-23 07:00:00'),
      issues: $issues,
      timeline: $timeline,
      channels: $channels,
      errorCount: $errorCount,
      warningCount: $warningCount,
      chartPng: app(ChartRenderer::class)->render(
         array_map(fn (TimelineBucket $bucket): string => $bucket->label, $timeline),
         $collected->errorSeries(),
         $collected->warningSeries(),
      ),
   )))->render();

   file_put_contents(__DIR__.'/../demo.html', $html);

   expect($html)->toContain('data:image/png;base64,')
      ->and($html)->toContain('FURTHER WARNINGS');
});
