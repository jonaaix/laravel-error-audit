<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Data\LogEntry;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Aaix\LaravelErrorAudit\Mail\ErrorAuditMail;
use Aaix\LaravelErrorAudit\Tests\ErrorAuditReportFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

function renderAudit(?AuditReport $report = null): string
{
   return (new ErrorAuditMail($report ?? ErrorAuditReportFactory::report()))->render();
}

function renderAuditText(AuditReport $report): string
{
   $content = (new ErrorAuditMail($report))->content();

   return view($content->text, $content->with)->render();
}

/**
 * @param  list<AuditedIssue>  $issues
 */
function reportWith(array $issues, int $errors = 1, int $warnings = 0, int $days = 1): AuditReport
{
   return new AuditReport(
      applicationName: 'Acme IMS',
      periodStart: Carbon::parse('2026-07-23 07:00:00')->subDays($days),
      periodEnd: Carbon::parse('2026-07-23 07:00:00'),
      issues: $issues,
      timeline: [],
      channels: ['daily', 'nginx', 'failed-jobs'],
      errorCount: $errors,
      warningCount: $warnings,
   );
}

function manyIssues(int $count): array
{
   return array_map(fn (int $index): AuditedIssue => new AuditedIssue(
      group: ErrorAuditReportFactory::group('i'.$index, 'App\Exceptions\Failure'.$index, 2),
      title: 'Failure'.$index.'End',
      message: str_repeat('The warehouse rejected the order. ', 14),
      stackFrames: array_fill(0, 3, 'app/Services/Integrations/Warehouse/OutboundOrderSynchroniser.php:132'),
   ), range(1, $count));
}

function mailText(string $html): string
{
   $body = substr($html, (int) strpos($html, '<body'));

   return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $body)))));
}

it('opens with the application, the period and the two counts', function (): void {
   $html = renderAudit();

   expect($html)->toContain("Laravel Error Audit – 23.07.2026 – 1\u{A0}day")
      ->and($html)->toContain('Acme IMS · 22.07.2026 07:00 – 23.07.2026 07:00')
      ->and(mailText($html))->toContain('526 ERRORS 3 types 1,444 WARNINGS 2 types');
});

it('keeps the row of a level nothing was logged on, without types', function (): void {
   expect(mailText(renderAudit(reportWith(manyIssues(1), errors: 2))))->toContain('2 ERRORS 1 type 0 WARNINGS ISSUES');
});

it('leads the subject with the Audit keyword and date, then the two counts, then the app', function (): void {
   $envelope = (new ErrorAuditMail(ErrorAuditReportFactory::report()))->envelope();

   expect($envelope->subject)->toBe('Audit 23.07. — 526 ERRORS · 1.444 WARNINGS — Acme IMS');
});

it('keeps the same subject for one error and no warning', function (): void {
   expect((new ErrorAuditMail(reportWith([], errors: 1, warnings: 0)))->envelope()->subject)
      ->toBe('Audit 23.07. — 1 ERRORS · 0 WARNINGS — Acme IMS');
});

it('shows the message, the code and how often an issue occurred', function (): void {
   $html = renderAudit(reportWith([new AuditedIssue(
      group: ErrorAuditReportFactory::group('a', 'App\Exceptions\ExportTimeout', 4, channel: 'failed-jobs'),
      title: 'ExportTimeout',
      message: 'Export <b>stopped</b> after 300 seconds',
      stackFrames: ['app/Exports/StockExport.php:97 App\Exports\StockExport->run()'],
   )]));

   expect($html)->toContain('ExportTimeout')
      ->and(mailText($html))->toContain('ERROR ExportTimeout last seen 03:21 × 4 Export')
      ->and($html)->toContain('Export &lt;b&gt;stopped&lt;/b&gt; after 300 seconds')
      ->and($html)->toContain('app/Exports/StockExport.php:97')
      ->and($html)->not->toContain('StockExport-&gt;run()')
      ->and($html)->toContain('Read from daily, nginx and failed jobs.');
});

it('puts errors before warnings', function (): void {
   $html = renderAudit();

   expect(strpos($html, '>PaymentDeclined<'))->toBeLessThan(strpos($html, '>NotFoundHttpException<'));
});

it('groups the issues by channel, failed jobs last', function (): void {
   $text = mailText(renderAudit(reportWith([
      ErrorAuditReportFactory::issue(ErrorAuditReportFactory::group('a', 'ExportTimeout', 4, channel: 'failed-jobs')),
      ErrorAuditReportFactory::issue(ErrorAuditReportFactory::group('b', 'QueryException', 3)),
      ErrorAuditReportFactory::issue(ErrorAuditReportFactory::group('c', 'UpstreamTimeout', 2, LogLevelEnum::Warning, 'nginx')),
      ErrorAuditReportFactory::issue(ErrorAuditReportFactory::group('d', 'ErrorException', 1, LogLevelEnum::Warning)),
   ])));

   expect($text)->toMatch('/DAILY · log channel 2 issues .*QueryException.*ErrorException.* NGINX · log channel 1 issue .*UpstreamTimeout.* QUEUE · failed jobs 1 issue .*ExportTimeout/');
});

it('names the channel once when there is only one', function (string $channel, string $name): void {
   $issue = ErrorAuditReportFactory::issue(ErrorAuditReportFactory::group('a', 'ExportTimeout', 4, channel: $channel));

   expect(mailText(renderAudit(reportWith([$issue]))))->toContain("ISSUES · $name 1 issue");
})->with([
   ['daily', 'daily'],
   ['failed-jobs', 'failed jobs'],
]);

it('lists an issue seen on several channels once and names the others', function (): void {
   $group = ErrorAuditReportFactory::group('a', 'ExportTimeout', 1);
   $group->add(new LogEntry(Carbon::parse('2026-07-23 05:00'), LogLevelEnum::Error, 'failed-jobs', 'production', 'Stopped'));

   $text = mailText(renderAudit(reportWith([ErrorAuditReportFactory::issue($group)], errors: 2)));

   expect($text)->toContain('ISSUES · daily 1 issue ERROR ExportTimeout also in failed jobs · last seen 05:00 × 2');
});

it('adds the date to the times of a report over several days', function (): void {
   $html = renderAudit(reportWith(manyIssues(1), days: 7));

   expect($html)->toContain("23.07.2026 – 7\u{A0}days")
      ->and($html)->toContain('last seen 23.07. 03:07');
});

it('lists the issues beyond the limit in one line each', function (): void {
   config()->set('error-audit.detailed_issues', 2);

   $html = renderAudit(reportWith(manyIssues(4), errors: 8));

   expect(substr_count($html, 'The warehouse rejected'))->toBe(2 * 14)
      ->and($html)->toContain('FURTHER ERRORS')
      ->and($html)->toContain('Failure4End');
});

it('stays below the size Gmail cuts a mail off at', function (): void {
   $html = renderAudit(reportWith(manyIssues(400), errors: 800));

   expect(strlen($html))->toBeLessThan(100_000)
      ->and($html)->toContain('and 280 more');
});

it('says so when nothing was logged', function (): void {
   expect(renderAudit(reportWith([], errors: 0)))->toContain('No errors or warnings were logged during this period.');
});

it('leaves the chart out when none could be rendered', function (): void {
   expect(renderAudit())->not->toContain('<img');
});

it('embeds the chart in the sent mail and links it in the preview', function (): void {
   config()->set('mail.default', 'array');

   $report = ErrorAuditReportFactory::report(chartPng: 'chart-png');

   Mail::to('ops@example.com')->send(new ErrorAuditMail($report));

   $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
   $sent = $message->toString();

   expect($message->getAttachments())->toHaveCount(1)
      ->and($sent)->toContain('multipart/related')
      ->and($sent)->toContain(base64_encode('chart-png'))
      ->and($sent)->not->toContain('data:image')
      ->and($sent)->not->toContain('cid:chart')
      ->and(renderAudit($report))->toContain('data:image/png;base64,'.base64_encode('chart-png'));
});

it('ships a plain text alternative that keeps quotes readable', function (): void {
   $text = renderAuditText(reportWith([new AuditedIssue(
      group: ErrorAuditReportFactory::group('a', 'RuntimeException', 1),
      title: 'RuntimeException',
      message: "Table 'orders' doesn't exist",
      stackFrames: ['app/Services/Import.php:10 Import->run()'],
   )]));

   expect($text)->toContain('Acme IMS')
      ->and($text)->toContain("Table 'orders' doesn't exist")
      ->and($text)->toContain('ERROR · once · daily')
      ->and($text)->toContain('app/Services/Import.php:10 Import->run()')
      ->and($text)->not->toContain('<');
});
