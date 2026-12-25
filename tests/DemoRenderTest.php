<?php

declare(strict_types=1);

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

   $issue = function (string $class, int $count, string $channel, string $first, string $last, string $message, array $frames, LogLevelEnum $level = LogLevelEnum::Error): AuditedIssue {
      $group = new IssueGroup($class, $level, $class, $message);

      foreach (range(1, $count) as $occurrence) {
         $group->add(new LogEntry(
            loggedAt: Carbon::parse($occurrence === $count ? $last : $first),
            level: $level,
            channel: $channel,
            environment: 'production',
            message: $message,
            exceptionClass: $class,
            stackFrames: $frames,
         ));
      }

      return new AuditedIssue($group, $class, $message, $frames);
   };

   $errors = [0, 0, 1, 0, 2, 1, 0, 1, 0, 3, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 14, 16, 9, 5];
   $warnings = [2, 3, 4, 5, 6, 7, 6, 5, 4, 6, 5, 4, 3, 2, 2, 1, 1, 1, 1, 2, 3, 4, 3, 2];
   $start = Carbon::parse('2026-07-22 07:00:00');

   $timeline = array_map(function (int $hour) use ($errors, $warnings, $start): TimelineBucket {
      $moment = $start->copy()->addHours($hour);

      return new TimelineBucket($moment->format('Y-m-d H'), $moment, $moment->format('H'), $errors[$hour], $warnings[$hour]);
   }, array_keys($errors));

   $labels = array_map(fn (TimelineBucket $bucket): string => $bucket->label, $timeline);
   $charts = app(ChartRenderer::class);

   $report = new AuditReport(
      applicationName: 'Acme IMS',
      periodStart: $start,
      periodEnd: Carbon::parse('2026-07-23 07:00:00'),
      issues: [
         $issue('QueryException', 24, 'daily', '2026-07-23 03:00', '2026-07-23 05:41', "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'acme.reconciliations' doesn't exist", ['app/Services/Reconciliation/BatchWriter.php:88', 'app/Jobs/ReconcileOrdersJob.php:41', 'app/Console/ReconcileCmd.php:27']),
         $issue('RuntimeException', 17, 'failed-jobs', '2026-07-23 03:04', '2026-07-23 04:56', 'ERP rejected the order for {email}: field "vat_ref" is required', ['app/Services/Erp/OrderSync.php:132', 'app/Jobs/SyncOrderJob.php:58']),
         $issue('PaymentDeclined', 8, 'daily', '2026-07-22 09:12', '2026-07-22 17:20', 'Provider declined card {card-number} with code 51', ['app/Services/Payment/Checkout.php:214', 'app/Http/Controllers/PaymentController.php:63']),
         $issue('ExportTimeout', 4, 'failed-jobs', '2026-07-23 05:10', '2026-07-23 06:32', 'Export stopped after 300 seconds at row 48,210', ['app/Exports/StockExport.php:97', 'app/Jobs/ExportStockJob.php:35']),
         $issue('UpstreamTimeout', 63, 'nginx', '2026-07-22 07:02', '2026-07-23 06:51', 'Image resizer did not respond within 5 seconds', ['app/Services/Media/Resizer.php:51'], LogLevelEnum::Warning),
         $issue('ErrorException', 19, 'daily', '2026-07-22 08:15', '2026-07-23 06:40', 'Implicitly marking parameter $options as nullable is deprecated', ['app/Support/LegacyImport.php:18'], LogLevelEnum::Warning),
      ],
      timeline: $timeline,
      channels: ['daily', 'nginx', 'failed-jobs'],
      errorCount: array_sum($errors),
      warningCount: array_sum($warnings),
      errorChartPng: $charts->render($labels, $errors, '#e7000b'),
      warningChartPng: $charts->render($labels, $warnings, '#e17100'),
   );

   $html = (new ErrorAuditMail($report))->render();

   file_put_contents(__DIR__.'/../demo.html', $html);

   expect($html)->toContain('4 different, up to 16 per hour')
      ->and($html)->toContain('Further warnings');
});
