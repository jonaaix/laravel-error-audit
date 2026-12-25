<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Data;

use Illuminate\Support\Carbon;

final class AuditReport
{
   /**
    * @param  list<AuditedIssue>  $issues  Errors before warnings, most frequent first.
    * @param  list<TimelineBucket>  $timeline
    * @param  list<string>  $channels
    */
   public function __construct(
      public readonly string $applicationName,
      public readonly Carbon $periodStart,
      public readonly Carbon $periodEnd,
      public readonly array $issues,
      public readonly array $timeline,
      public readonly array $channels,
      public readonly int $errorCount,
      public readonly int $warningCount,
      public readonly ?string $errorChartPng = null,
      public readonly ?string $warningChartPng = null,
   ) {}

   public function errorTypeCount(): int
   {
      return count(array_filter($this->issues, fn (AuditedIssue $issue): bool => $issue->isError()));
   }

   public function warningTypeCount(): int
   {
      return $this->issueTypeCount() - $this->errorTypeCount();
   }

   public function issueTypeCount(): int
   {
      return count($this->issues);
   }

   /**
    * @return list<AuditedIssue>
    */
   public function detailedIssues(int $limit): array
   {
      return array_slice($this->issues, 0, $limit);
   }

   /**
    * @return list<AuditedIssue>
    */
   public function remainingIssues(int $limit): array
   {
      return array_slice($this->issues, $limit);
   }

   public function errorPeak(): int
   {
      return max([0, ...array_map(fn (TimelineBucket $bucket): int => $bucket->errors, $this->timeline)]);
   }

   public function warningPeak(): int
   {
      return max([0, ...array_map(fn (TimelineBucket $bucket): int => $bucket->warnings, $this->timeline)]);
   }

   public function isHourly(): bool
   {
      return count($this->timeline) < 2
         || $this->timeline[0]->startsAt->diffInHours($this->timeline[1]->startsAt) <= 1;
   }

   public function isEmpty(): bool
   {
      return $this->issues === [];
   }
}
