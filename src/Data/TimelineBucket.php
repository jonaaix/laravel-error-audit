<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Data;

use Illuminate\Support\Carbon;

final class TimelineBucket
{
   /** @var array<string, int> */
   private array $counts = [];

   public function __construct(
      public readonly string $key,
      public readonly Carbon $startsAt,
      public readonly string $label,
      public int $errors = 0,
      public int $warnings = 0,
   ) {}

   public function add(IssueGroup $group): void
   {
      if ($group->level->isError()) {
         $this->errors++;
      } else {
         $this->warnings++;
      }

      $this->counts[$group->fingerprint] = $this->countOf($group) + 1;
   }

   public function countOf(IssueGroup $group): int
   {
      return $this->counts[$group->fingerprint] ?? 0;
   }

   public function total(): int
   {
      return $this->errors + $this->warnings;
   }
}
