<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Console;

use Aaix\LaravelErrorAudit\Contracts\AuditProgress;
use Illuminate\Console\OutputStyle;

/**
 * Renders the run live on the console: one bold line per phase, with gray
 * detail lines beneath it.
 */
class ConsoleProgress implements AuditProgress
{
   public function __construct(private readonly OutputStyle $output) {}

   public function phase(string $description): void
   {
      $this->output->newLine();
      $this->output->writeln('  <options=bold>'.$description.'</>');
   }

   public function detail(string $description): void
   {
      $this->output->writeln('  <fg=gray>'.$description.'</>');
   }
}
