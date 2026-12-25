<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Support;

use Aaix\LaravelErrorAudit\Contracts\AuditProgress;

final class NullProgress implements AuditProgress
{
   public function phase(string $description): void {}

   public function detail(string $description): void {}
}
