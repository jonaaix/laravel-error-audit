<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Charts;

final readonly class AxisScale
{
   public const STEPS = 4;

   private const STEP_SIZES = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10];

   private function __construct(public int $step) {}

   public static function for(int $maximum): self
   {
      $needed = max(1, (int) ceil($maximum / self::STEPS));
      $magnitude = 10 ** (strlen((string) $needed) - 1);

      foreach (self::STEP_SIZES as $size) {
         $step = $size * $magnitude;

         if ($step >= $needed && floor($step) === (float) $step) {
            return new self((int) $step);
         }
      }

      return new self($needed);
   }

   public function ceiling(): int
   {
      return $this->step * self::STEPS;
   }

   public function label(int $step): string
   {
      return number_format($this->step * $step);
   }
}
