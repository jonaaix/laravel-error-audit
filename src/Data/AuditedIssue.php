<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Data;

final class AuditedIssue
{
   /**
    * @param  list<string>  $stackFrames
    */
   public function __construct(
      public readonly IssueGroup $group,
      public readonly string $title,
      public readonly ?string $message = null,
      public readonly array $stackFrames = [],
   ) {}

   public function isError(): bool
   {
      return $this->group->level->isError();
   }
}
