<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Analysis;

use Aaix\LaravelErrorAudit\Data\IssueGroup;
use Aaix\LaravelErrorAudit\Data\TimelineBucket;

final class CollectedLogs
{
   private const CHARTED_SERIES = 5;

   /**
    * @param  array<string, IssueGroup>  $groups
    * @param  list<TimelineBucket>  $timeline
    * @param  list<string>  $channels
    */
   public function __construct(
      public readonly array $groups,
      public readonly array $timeline,
      public readonly array $channels,
      public readonly int $errorCount,
      public readonly int $warningCount,
   ) {}

   /**
    * @return list<IssueGroup>
    */
   public function groupsBySeverity(): array
   {
      $groups = array_values($this->groups);

      usort($groups, fn (IssueGroup $a, IssueGroup $b): int => [$b->level->isError(), $b->count()] <=> [$a->level->isError(), $a->count()]);

      return $groups;
   }

   /**
    * @return list<list<int>>
    */
   public function errorSeries(): array
   {
      return $this->series(array_filter($this->groupsBySeverity(), fn (IssueGroup $group): bool => $group->level->isError()));
   }

   /**
    * @return list<list<int>>
    */
   public function warningSeries(): array
   {
      return $this->series(array_filter($this->groupsBySeverity(), fn (IssueGroup $group): bool => ! $group->level->isError()));
   }

   /**
    * One series per issue, the most frequent first. The last one sums up all that are left.
    *
    * @param  array<int, IssueGroup>  $groups
    * @return list<list<int>>
    */
   private function series(array $groups): array
   {
      $leading = array_slice($groups, 0, self::CHARTED_SERIES - 1);
      $rest = array_slice($groups, self::CHARTED_SERIES - 1);

      return array_map($this->countsOverTime(...), array_filter([
         ...array_map(fn (IssueGroup $group): array => [$group], $leading),
         $rest,
      ]));
   }

   /**
    * @param  list<IssueGroup>  $groups
    * @return list<int>
    */
   private function countsOverTime(array $groups): array
   {
      return array_map(
         fn (TimelineBucket $bucket): int => array_sum(array_map($bucket->countOf(...), $groups)),
         $this->timeline,
      );
   }
}
