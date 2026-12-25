<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Contracts;

interface ChartRenderer
{
   public const WIDTH = 252;

   /**
    * Render one bar per value as a PNG shown at WIDTH, or return null when this
    * environment cannot produce one. A missing chart degrades the report; it
    * never breaks it.
    *
    * @param  list<string>  $labels
    * @param  list<int>  $values
    */
   public function render(array $labels, array $values, string $colour): ?string;
}
