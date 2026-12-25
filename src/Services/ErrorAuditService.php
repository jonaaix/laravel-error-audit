<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Services;

use Aaix\LaravelErrorAudit\Analysis\CollectedLogs;
use Aaix\LaravelErrorAudit\Analysis\LogCollector;
use Aaix\LaravelErrorAudit\Contracts\AuditProgress;
use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Data\TimelineBucket;
use Aaix\LaravelErrorAudit\ErrorAudit;
use Aaix\LaravelErrorAudit\Redaction\IssueRedactor;
use Aaix\LaravelErrorAudit\Support\NullProgress;
use Illuminate\Support\Carbon;

class ErrorAuditService
{
   private const ERROR_COLOUR = '#e7000b';

   private const WARNING_COLOUR = '#e17100';

   public function __construct(
      private readonly LogCollector $collector,
      private readonly IssueRedactor $issueRedactor,
      private readonly ErrorAudit $errorAudit,
      private readonly ChartRenderer $chartRenderer,
   ) {}

   public function generate(
      ?Carbon $since = null,
      ?Carbon $until = null,
      ?AuditProgress $progress = null,
   ): AuditReport {
      $progress ??= new NullProgress;
      $until ??= Carbon::now();
      $since ??= $until->copy()->sub($this->period());
      $timezone = $this->errorAudit->timezone();

      $progress->phase('Collecting entries — log channels and failed jobs');
      $collected = $this->collector->collect($since, $until, $this->errorAudit->minimumLevel(), $timezone);
      $progress->detail($this->describe($collected));

      $progress->phase('Rendering the timeline charts');
      $labels = array_map(fn (TimelineBucket $bucket): string => $bucket->label, $collected->timeline);
      $errors = array_map(fn (TimelineBucket $bucket): int => $bucket->errors, $collected->timeline);
      $warnings = array_map(fn (TimelineBucket $bucket): int => $bucket->warnings, $collected->timeline);
      $errorChartPng = $this->chartRenderer->render($labels, $errors, self::ERROR_COLOUR);
      $warningChartPng = $this->chartRenderer->render($labels, $warnings, self::WARNING_COLOUR);
      $progress->detail(($errorChartPng ?? $warningChartPng) !== null ? 'rendered with GD' : 'skipped — nothing to draw, or ext-gd not available');

      return new AuditReport(
         applicationName: (string) config('app.name', 'Laravel'),
         periodStart: $since->copy()->setTimezone($timezone),
         periodEnd: $until->copy()->setTimezone($timezone),
         issues: array_map(
            $this->issueRedactor->redact(...),
            $this->errorAudit->applyIssueFilters($collected->groupsBySeverity()),
         ),
         timeline: $collected->timeline,
         channels: $collected->channels,
         errorCount: $collected->errorCount,
         warningCount: $collected->warningCount,
         errorChartPng: $errorChartPng,
         warningChartPng: $warningChartPng,
      );
   }

   public function period(): \DateInterval
   {
      $period = (string) $this->errorAudit->value('period', '24 hours');

      return \DateInterval::createFromDateString($period) ?: \DateInterval::createFromDateString('24 hours');
   }

   private function describe(CollectedLogs $collected): string
   {
      return sprintf(
         '%s errors and %s warnings on %s → %d distinct issue types',
         number_format($collected->errorCount),
         number_format($collected->warningCount),
         $collected->channels !== [] ? implode(', ', $collected->channels) : 'no channels',
         count($collected->groups),
      );
   }
}
