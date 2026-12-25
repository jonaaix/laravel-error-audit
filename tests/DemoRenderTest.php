<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Charts\GdChartRenderer;
use Aaix\LaravelErrorAudit\Charts\TimelineSeriesBuilder;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Aaix\LaravelErrorAudit\Mail\ErrorAuditMail;
use Aaix\LaravelErrorAudit\Tests\ErrorAuditReportFactory;

/**
 * Renders demo.html in the project root — a browsable preview of the report
 * email with every visual state on display. Running the suite keeps it
 * current, so the committed file never drifts from the templates.
 */
it('renders the demo report to demo.html', function (): void {
   $groups = [
      'a1' => ErrorAuditReportFactory::group('a1', 'Illuminate\Database\QueryException', 24, LogLevelEnum::Error, 'daily'),
      'a2' => ErrorAuditReportFactory::group('a2', 'App\Exceptions\PaymentDeclined', 8, LogLevelEnum::Error, 'daily'),
      'a3' => ErrorAuditReportFactory::group('a3', 'ErrorException', 19, LogLevelEnum::Warning, 'daily'),
      'q1' => ErrorAuditReportFactory::group('q1', 'RuntimeException', 17, LogLevelEnum::Error, 'failed-jobs'),
      'q2' => ErrorAuditReportFactory::group('q2', 'App\Exceptions\ExportTimeout', 4, LogLevelEnum::Error, 'failed-jobs'),
      'n1' => ErrorAuditReportFactory::group('n1', 'UpstreamTimeout', 63, LogLevelEnum::Warning, 'nginx'),
   ];

   $base = ErrorAuditReportFactory::report();

   $report = new AuditReport(
      applicationName: 'Acme IMS',
      periodStart: $base->periodStart,
      periodEnd: $base->periodEnd,
      issues: array_map(ErrorAuditReportFactory::issue(...), array_values($groups)),
      timeline: $base->timeline,
      channels: ['daily', 'nginx', 'failed-jobs'],
      errorCount: 53,
      warningCount: 82,
      chartPng: app(GdChartRenderer::class)->render(
         $base->timeline,
         app(TimelineSeriesBuilder::class)->build($groups, $base->timeline),
      ),
   );

   $html = (new ErrorAuditMail($report))->render();

   file_put_contents(__DIR__.'/../demo.html', $html);

   expect($html)->toContain('audit-channel-divider')
      ->and($html)->toContain('audit-badge-queue');
});
