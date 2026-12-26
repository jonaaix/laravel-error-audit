<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Contracts;

interface ChartRenderer
{
   public const WIDTH = 560;

   /**
    * Render errors and warnings over time as one PNG shown at WIDTH, or return
    * null when this environment cannot produce one. A missing chart degrades the
    * report; it never breaks it.
    *
    * @param  list<string>  $labels  One per time bucket.
    * @param  list<list<int>>  $errors  One series per stacked segment, each with one count per bucket.
    * @param  list<list<int>>  $warnings
    */
   public function render(array $labels, array $errors, array $warnings): ?string;
}
