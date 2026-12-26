<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Analysis\CollectedLogs;
use Aaix\LaravelErrorAudit\Data\IssueGroup;
use Aaix\LaravelErrorAudit\Data\LogEntry;
use Aaix\LaravelErrorAudit\Data\TimelineBucket;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Illuminate\Support\Carbon;

/**
 * @param  array<string, array{0: LogLevelEnum, 1: list<int>}>  $issues  Occurrences per hour, keyed by name.
 */
function collected(array $issues): CollectedLogs
{
   $timeline = array_map(
      fn (int $hour): TimelineBucket => new TimelineBucket((string) $hour, Carbon::parse('2026-07-23')->addHours($hour), (string) $hour),
      range(0, 1),
   );
   $groups = [];

   foreach ($issues as $name => [$level, $counts]) {
      $groups[$name] = new IssueGroup($name, $level, $name, $name);

      foreach ($counts as $hour => $count) {
         for ($occurrence = 0; $occurrence < $count; $occurrence++) {
            $groups[$name]->add(new LogEntry($timeline[$hour]->startsAt, $level, 'daily', 'production', $name));
            $timeline[$hour]->add($groups[$name]);
         }
      }
   }

   return new CollectedLogs($groups, $timeline, ['daily'], 0, 0);
}

it('counts each issue over time, the most frequent first', function (): void {
   $logs = collected([
      'rare' => [LogLevelEnum::Error, [0, 1]],
      'frequent' => [LogLevelEnum::Critical, [3, 2]],
      'notice' => [LogLevelEnum::Warning, [4, 0]],
   ]);

   expect($logs->errorSeries())->toBe([[3, 2], [0, 1]])
      ->and($logs->warningSeries())->toBe([[4, 0]])
      ->and($logs->timeline[0]->errors)->toBe(3)
      ->and($logs->timeline[0]->warnings)->toBe(4);
});

it('sums up every issue beyond the fourth in the last series', function (): void {
   $logs = collected([
      'a' => [LogLevelEnum::Error, [9, 0]],
      'b' => [LogLevelEnum::Error, [8, 0]],
      'c' => [LogLevelEnum::Error, [7, 0]],
      'd' => [LogLevelEnum::Error, [6, 0]],
      'e' => [LogLevelEnum::Error, [2, 1]],
      'f' => [LogLevelEnum::Error, [1, 1]],
   ]);

   expect($logs->errorSeries())->toBe([[9, 0], [8, 0], [7, 0], [6, 0], [3, 2]])
      ->and($logs->warningSeries())->toBe([]);
});
