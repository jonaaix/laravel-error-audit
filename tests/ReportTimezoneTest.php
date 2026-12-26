<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Data\TimelineBucket;
use Aaix\LaravelErrorAudit\Mail\ErrorAuditMail;
use Aaix\LaravelErrorAudit\Services\ErrorAuditService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
   $this->log = tempnam(sys_get_temp_dir(), 'error-audit').'.log';

   config()->set('app.timezone', 'UTC');
   config()->set('logging.channels', ['daily' => ['driver' => 'single', 'path' => $this->log]]);
   config()->set('error-audit.timezone', 'Europe/Berlin');
});

afterEach(function (): void {
   @unlink($this->log);
   @unlink(substr($this->log, 0, -4));
});

/**
 * @param  list<string>  $times
 */
function reportOn(string $log, array $times, string $since, string $until): AuditReport
{
   file_put_contents($log, implode("\n", array_map(fn (string $time): string => "[$time] production.ERROR: Import failed", $times)));

   return app(ErrorAuditService::class)->generate(Carbon::parse($since), Carbon::parse($until));
}

/**
 * @return array<string, int>
 */
function errorsPerBucket(AuditReport $report): array
{
   $errors = [];

   foreach (array_filter($report->timeline, fn (TimelineBucket $bucket): bool => $bucket->errors > 0) as $bucket) {
      $errors[$bucket->startsAt->format('d.m. H:i P')] = $bucket->errors;
   }

   return $errors;
}

it('shows every time in the configured timezone', function (): void {
   $report = reportOn($this->log, ['2026-07-22 22:30:00', '2026-07-22 23:10:00'], '2026-07-21 23:00:00', '2026-07-22 23:00:00');
   $mail = new ErrorAuditMail($report);
   $text = view('error-audit::mail.report-text', $mail->content()->with)->render();

   expect($report->errorCount)->toBe(1)
      ->and($mail->envelope()->subject)->toStartWith('Audit 23.07. — ')
      ->and($mail->render())->toContain('22.07.2026 01:00 – 23.07.2026 01:00')->toContain('last seen 00:30')
      ->and($text)->toContain('22 Jul 2026, 01:00 – 23 Jul 2026, 01:00')
      ->and(errorsPerBucket($report))->toBe(['23.07. 00:00 +02:00' => 1])
      ->and($report->timeline[0]->label)->toBe('01');
});

it('keeps the timezone of the application when none is configured', function (?string $timezone): void {
   config()->set('error-audit.timezone', $timezone);

   $report = reportOn($this->log, ['2026-07-22 22:30:00'], '2026-07-21 23:00:00', '2026-07-22 23:00:00');

   expect((new ErrorAuditMail($report))->render())->toContain('21.07.2026 23:00 – 22.07.2026 23:00')->toContain('last seen 22:30')
      ->and(errorsPerBucket($report))->toBe(['22.07. 22:00 +00:00' => 1]);
})->with([null, '']);

it('uses winter time in winter', function (): void {
   $report = reportOn($this->log, ['2026-12-22 05:30:00'], '2026-12-21 06:00:00', '2026-12-22 06:00:00');

   expect((new ErrorAuditMail($report))->render())->toContain('22.12.2026 07:00')->toContain('last seen 06:30')
      ->and(errorsPerBucket($report))->toBe(['22.12. 06:00 +01:00' => 1]);
});

it('keeps the two hours apart that share a name when summer time ends', function (string $since, int $buckets): void {
   $report = reportOn($this->log, ['2026-10-25 00:30:00', '2026-10-25 01:30:00', '2026-10-25 01:40:00'], $since, '2026-10-25 06:00:00');

   expect($report->timeline)->toHaveCount($buckets)
      ->and(max(errorsPerBucket($report)))->toBe(2)
      ->and(array_sum(errorsPerBucket($report)))->toBe($report->errorCount);
})->with([
   'a whole day' => ['2026-10-24 06:00:00', 25],
   'from the first of the two hours' => ['2026-10-25 00:15:00', 7],
]);

it('starts in the second of the two hours when the period does', function (): void {
   $report = reportOn($this->log, ['2026-10-25 01:30:00'], '2026-10-25 01:15:00', '2026-10-25 06:00:00');

   expect($report->timeline)->toHaveCount(6)
      ->and($report->timeline[0]->startsAt->toIso8601String())->toBe('2026-10-25T02:00:00+01:00')
      ->and(errorsPerBucket($report))->toBe(['25.10. 02:00 +01:00' => 1]);
});

it('skips the hour that does not exist when summer time begins', function (): void {
   $report = reportOn($this->log, ['2026-03-29 00:30:00', '2026-03-29 01:30:00'], '2026-03-28 06:00:00', '2026-03-29 06:00:00');
   $labels = array_map(fn (TimelineBucket $bucket): string => $bucket->label, $report->timeline);

   expect($labels)->toHaveCount(25)->not->toContain('02')
      ->and(errorsPerBucket($report))->toBe(['29.03. 01:00 +01:00' => 1, '29.03. 03:00 +02:00' => 1]);
});

it('starts a day at midnight in the configured timezone', function (): void {
   $report = reportOn($this->log, ['2026-10-24 21:30:00', '2026-10-24 22:30:00', '2026-10-25 23:30:00'], '2026-10-20 06:00:00', '2026-10-27 06:00:00');

   expect($report->timeline)->toHaveCount(8)
      ->and(errorsPerBucket($report))->toBe([
         '24.10. 00:00 +02:00' => 1,
         '25.10. 00:00 +02:00' => 1,
         '26.10. 00:00 +01:00' => 1,
      ]);
});

it('converts a log line that carries its own offset', function (): void {
   $report = reportOn($this->log, ['2026-07-22T18:30:00+00:00', '2026-07-22T14:30:00-04:00'], '2026-07-22 06:00:00', '2026-07-23 06:00:00');

   expect(errorsPerBucket($report))->toBe(['22.07. 20:00 +02:00' => 2]);
});

it('selects failed jobs by the times they were stored with', function (): void {
   config()->set('queue.failed', ['driver' => 'database-uuids', 'database' => 'testing', 'table' => 'failed_jobs']);
   Schema::create('failed_jobs', function ($table): void {
      $table->id();
      $table->text('connection');
      $table->text('queue');
      $table->longText('payload');
      $table->longText('exception');
      $table->timestamp('failed_at');
   });

   foreach (['2026-07-22 05:30:00', '2026-07-22 06:30:00', '2026-07-23 05:30:00', '2026-07-23 06:30:00'] as $failedAt) {
      DB::table('failed_jobs')->insert([
         'connection' => 'redis',
         'queue' => 'default',
         'payload' => '{}',
         'exception' => 'RuntimeException: Order gone',
         'failed_at' => $failedAt,
      ]);
   }

   $report = reportOn($this->log, [], '2026-07-22 06:00:00', '2026-07-23 06:00:00');

   expect(errorsPerBucket($report))->toBe(['22.07. 08:00 +02:00' => 1, '23.07. 07:00 +02:00' => 1]);
});
