<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Mail\ErrorAuditMail;
use Aaix\LaravelErrorAudit\Tests\ErrorAuditReportFactory;

function renderAudit(): string
{
   return (new ErrorAuditMail(ErrorAuditReportFactory::report()))->render();
}

it('opens with the package name and the analysed period', function (): void {
   $html = renderAudit();

   expect($html)->toContain('Laravel Error Audit')
      ->and($html)->toContain('23.07.2026')
      ->and($html)->toContain('1 day')
      ->and($html)->toContain('Acme IMS')
      ->and($html)->toContain('22.07.2026 07:00');
});

it('summarises errors and warnings with their own type counts', function (): void {
   $html = renderAudit();

   expect($html)->toContain('526')
      ->and($html)->toContain('Errors')
      ->and($html)->toContain('3 types')
      ->and($html)->toContain('1.444')
      ->and($html)->toContain('Warnings')
      ->and($html)->toContain('2 types');
});

it('separates the two summaries by colour as well as by wording', function (): void {
   $html = renderAudit();

   expect($html)->toContain('#DC2626')
      ->and($html)->toContain('#B45309');
});

it('keeps the header, summary and issues in that order', function (): void {
   $html = renderAudit();

   expect(strpos($html, 'Laravel Error Audit'))->toBeLessThan(strpos($html, 'audit-summary-count'))
      ->and(strpos($html, 'audit-summary-count'))->toBeLessThan(strpos($html, 'QueryException'));
});

it('embeds the rendered chart as a picture', function (): void {
   $report = ErrorAuditReportFactory::report(chartPng: 'fake-png-bytes');
   $html = (new ErrorAuditMail($report))->render();

   expect($html)->toContain('<img')
      ->and($html)->toContain(base64_encode('fake-png-bytes'));
});

it('leaves the chart out when none could be rendered', function (): void {
   expect(renderAudit())->not->toContain('<img');
});

it('keeps the order of the report', function (): void {
   $html = renderAudit();

   expect(strpos($html, 'QueryException'))->toBeLessThan(strpos($html, 'NotFoundHttpException'));
});

it('inlines the packaged theme instead of the framework default', function (): void {
   expect(renderAudit())->toContain('audit-summary');
});

it('leads the subject with the Audit keyword and date, then the two counts, then the app', function (): void {
   $envelope = (new ErrorAuditMail(ErrorAuditReportFactory::report()))->envelope();

   expect($envelope->subject)->toBe('Audit 23.07. — 526 ERRORS · 1.444 WARNINGS — Acme IMS');
});

it('ships a plain text alternative without markup', function (): void {
   $report = ErrorAuditReportFactory::report();
   $content = (new ErrorAuditMail($report))->content();

   expect($content->text)->toBe('error-audit::mail.report-text');

   $text = view($content->text, ['report' => $report])->render();

   expect($text)->toContain('Acme IMS')
      ->and($text)->toContain('QueryException')
      ->and($text)->toContain('app/Services/Import.php:20')
      ->and($text)->not->toContain('<table');
});

function multiChannelReport(): \Aaix\LaravelErrorAudit\Data\AuditReport
{
   $issue = fn (string $fingerprint, string $class, string $channel) => ErrorAuditReportFactory::issue(
      ErrorAuditReportFactory::group($fingerprint, $class, 3, channel: $channel),
   );

   return new \Aaix\LaravelErrorAudit\Data\AuditReport(
      applicationName: 'Acme IMS',
      periodStart: \Illuminate\Support\Carbon::parse('2026-07-22 07:00:00'),
      periodEnd: \Illuminate\Support\Carbon::parse('2026-07-23 07:00:00'),
      issues: [
         $issue('q1', 'App\Jobs\SyncFailure', 'failed-jobs'),
         $issue('a1', 'Illuminate\Database\QueryException', 'daily'),
         $issue('n1', 'UpstreamTimeout', 'nginx'),
      ],
      timeline: [],
      channels: ['daily', 'nginx', 'failed-jobs'],
      errorCount: 9,
      warningCount: 0,
   );
}

it('separates the issue list into one section per channel, queue always last', function (): void {
   $html = (new ErrorAuditMail(multiChannelReport()))->render();

   expect(substr_count($html, '<table class="audit-channel-divider'))->toBe(3)
      ->and($html)->toContain('class="audit-channel-divider audit-channel-divider-queue"')
      ->and($html)->toContain('DAILY')
      ->and($html)->toContain('NGINX')
      ->and($html)->toContain('QUEUE')
      ->and(strpos($html, 'DAILY'))->toBeLessThan(strpos($html, 'NGINX'))
      ->and(strrpos($html, 'QUEUE'))->toBeGreaterThan(strpos($html, 'NGINX'));
});

it('marks a failed job issue with a queue badge', function (): void {
   $html = (new ErrorAuditMail(multiChannelReport()))->render();

   expect($html)->toContain('audit-badge-queue');
});

it('draws no channel divider when every issue shares one channel', function (): void {
   $html = renderAudit();

   expect($html)->not->toContain('<table class="audit-channel-divider');
});
