<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\AuditReport;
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
function reportWith(array $issues, int $errors = 1, int $warnings = 0): AuditReport
{
   return new AuditReport(
      applicationName: 'Acme IMS',
      periodStart: Carbon::parse('2026-07-22 07:00:00'),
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

it('opens with the application, the period and the two counts', function (): void {
   $html = renderAudit();

   expect($html)->toContain('Acme IMS')
      ->and($html)->toContain('22 Jul 2026, 07:00 to 23 Jul 2026, 07:00')
      ->and($html)->toContain('>526</p>')
      ->and($html)->toContain('3 different, up to 61 per hour')
      ->and($html)->toContain('>1,444</p>')
      ->and($html)->toContain('2 different, up to 104 per hour');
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
      ->and($html)->toContain('4 times')
      ->and($html)->toContain('Export &lt;b&gt;stopped&lt;/b&gt; after 300 seconds')
      ->and($html)->toContain('app/Exports/StockExport.php:97')
      ->and($html)->not->toContain('StockExport-&gt;run()')
      ->and($html)->toContain('Failed job · 03:00 – 03:21')
      ->and($html)->toContain('Read from daily, nginx and failed jobs.');
});

it('puts errors before warnings', function (): void {
   $html = renderAudit();

   expect(strpos($html, '>PaymentDeclined<'))->toBeLessThan(strpos($html, '>NotFoundHttpException<'));
});

it('leaves out the section of a level nothing was logged on', function (): void {
   $html = renderAudit(reportWith([ErrorAuditReportFactory::issue(
      ErrorAuditReportFactory::group('w', 'UpstreamTimeout', 2, LogLevelEnum::Warning),
   )], errors: 0, warnings: 2));

   expect(substr_count($html, '>Errors<'))->toBe(1)
      ->and(substr_count($html, '>Warnings<'))->toBe(2);
});

it('lists the issues beyond the limit in one line each', function (): void {
   config()->set('error-audit.detailed_issues', 2);

   $html = renderAudit(reportWith(manyIssues(4), errors: 8));

   expect(substr_count($html, 'The warehouse rejected'))->toBe(2 * 14)
      ->and($html)->toContain('Further errors')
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

it('leaves the charts out when none could be rendered', function (): void {
   expect(renderAudit())->not->toContain('<img');
});

it('embeds the charts in the sent mail and links them in the preview', function (): void {
   config()->set('mail.default', 'array');

   $report = ErrorAuditReportFactory::report(errorChartPng: 'error-png', warningChartPng: 'warning-png');

   Mail::to('ops@example.com')->send(new ErrorAuditMail($report));

   $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
   $sent = $message->toString();

   expect($message->getAttachments())->toHaveCount(2)
      ->and($sent)->toContain('multipart/related')
      ->and($sent)->toContain(base64_encode('error-png'))
      ->and($sent)->not->toContain('data:image')
      ->and($sent)->not->toContain('cid:errors')
      ->and(renderAudit($report))->toContain('data:image/png;base64,'.base64_encode('warning-png'));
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
