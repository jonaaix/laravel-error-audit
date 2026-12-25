<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Http;

use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\ErrorAudit;
use Aaix\LaravelErrorAudit\Mail\ErrorAuditMail;
use Aaix\LaravelErrorAudit\Services\ErrorAuditService;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PreviewErrorAuditController
{
   private const CACHE_PREFIX = 'error-audit:preview:v2:';

   public function __construct(
      private readonly CacheRepository $cache,
      private readonly ErrorAudit $errorAudit,
   ) {}

   /**
    * Render the report in the browser exactly as it would be mailed.
    *
    * The generated report is cached, because reading the logs and rendering the
    * chart is too slow to sit between a template edit and seeing the result.
    * Append ?fresh=1 to rebuild it.
    *
    * The chart arrives as a data URI here rather than an embedded attachment,
    * since there is no message to attach it to. Everything else is identical.
    */
   public function __invoke(Request $request, ErrorAuditService $service): string
   {
      $until = $this->parseMoment($request->query('until')) ?? Carbon::now()->startOfHour();

      $interval = $this->parseInterval($request->query('since'));
      $since = $interval !== null
         ? $until->copy()->sub($interval)
         : $until->copy()->sub($service->period());

      $key = self::CACHE_PREFIX.md5($since->toIso8601String().$until->toIso8601String().$this->errorAudit->timezone());

      if ($request->boolean('fresh')) {
         $this->cache->forget($key);
      }

      $report = $this->cache->get($key);

      // Not remember(): an entry written before a deploy can come back as an
      // incomplete class, and a stale preview must not become a 500.
      if (! $report instanceof AuditReport) {
         $report = $service->generate($since, $until);

         $this->cache->put($key, $report, now()->addHours(6));
      }

      return (new ErrorAuditMail($report))->render();
   }

   private function parseMoment(mixed $value): ?Carbon
   {
      if (! is_string($value) || $value === '') {
         return null;
      }

      try {
         return Carbon::parse($value);
      } catch (\Throwable) {
         return null;
      }
   }

   private function parseInterval(mixed $value): ?\DateInterval
   {
      if (! is_string($value) || $value === '') {
         return null;
      }

      try {
         return \DateInterval::createFromDateString($value) ?: null;
      } catch (\Throwable) {
         return null;
      }
   }
}
