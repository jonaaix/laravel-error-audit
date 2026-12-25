<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Tests;

use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Data\IssueGroup;
use Aaix\LaravelErrorAudit\Data\LogEntry;
use Aaix\LaravelErrorAudit\Data\TimelineBucket;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Illuminate\Support\Carbon;

class ErrorAuditReportFactory
{
   public static function group(
      string $fingerprint,
      string $exceptionClass,
      int $occurrences,
      LogLevelEnum $level = LogLevelEnum::Error,
      string $channel = 'daily',
   ): IssueGroup {
      $group = new IssueGroup($fingerprint, $level, $exceptionClass, 'signature');
      $start = Carbon::parse('2026-07-23 03:00:00');

      for ($index = 0; $index < $occurrences; $index++) {
         $moment = $start->copy()->addMinutes($index * 7);

         $group->add(new LogEntry(
            loggedAt: $moment,
            level: $level,
            channel: $channel,
            environment: 'production',
            message: $exceptionClass.' number '.$index,
            exceptionClass: $exceptionClass,
            stackFrames: ['app/Services/Import.php:'.(10 + $index).' Import->run()'],
         ));
      }

      return $group;
   }

   public static function issue(IssueGroup $group): AuditedIssue
   {
      return new AuditedIssue(
         group: $group,
         title: $group->title(),
         message: $group->sample()?->message,
         stackFrames: $group->sample()?->stackFrames ?? [],
      );
   }

   public static function report(?string $errorChartPng = null, ?string $warningChartPng = null): AuditReport
   {
      $definitions = [
         ['a1', 'Illuminate\Database\QueryException', 412, LogLevelEnum::Error],
         ['b2', 'RedisException', 96, LogLevelEnum::Error],
         ['c3', 'App\Exceptions\PaymentDeclined', 18, LogLevelEnum::Error],
         ['e5', 'NotFoundHttpException', 1204, LogLevelEnum::Warning],
         ['d4', 'ErrorException', 240, LogLevelEnum::Warning],
      ];

      return new AuditReport(
         applicationName: 'Acme IMS',
         periodStart: Carbon::parse('2026-07-22 07:00:00'),
         periodEnd: Carbon::parse('2026-07-23 07:00:00'),
         issues: array_map(
            fn (array $definition): AuditedIssue => self::issue(
               self::group($definition[0], $definition[1], min($definition[2], 24), $definition[3]),
            ),
            $definitions,
         ),
         timeline: self::timeline(),
         channels: ['daily', 'queue'],
         errorCount: 526,
         warningCount: 1444,
         errorChartPng: $errorChartPng,
         warningChartPng: $warningChartPng,
      );
   }

   /**
    * @return list<TimelineBucket>
    */
   private static function timeline(): array
   {
      $shape = [
         [2, 11], [1, 8], [0, 6], [1, 9], [0, 5], [2, 7],
         [3, 12], [8, 24], [14, 31], [22, 44], [19, 38], [26, 52],
         [31, 61], [44, 77], [38, 66], [52, 92], [61, 104], [48, 88],
         [37, 71], [29, 58], [24, 49], [18, 41], [12, 33], [7, 20],
      ];

      $buckets = [];
      $cursor = Carbon::parse('2026-07-22 07:00:00');

      foreach ($shape as [$errors, $warnings]) {
         $buckets[] = new TimelineBucket(
            key: $cursor->format('Y-m-d H'),
            startsAt: $cursor->copy(),
            label: $cursor->format('H'),
            errors: $errors,
            warnings: $warnings,
         );

         $cursor->addHour();
      }

      return $buckets;
   }
}
