<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Data;

use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Illuminate\Support\Carbon;

final class IssueGroup
{
   private const TITLE_LENGTH = 100;

   private ?LogEntry $sample = null;

   /** @var array<string, int> */
   private array $bucketCounts = [];

   /** @var array<string, true> */
   private array $channels = [];

   private int $count = 0;

   private ?Carbon $firstSeen = null;

   private ?Carbon $lastSeen = null;

   public function __construct(
      public readonly string $fingerprint,
      public readonly LogLevelEnum $level,
      public readonly ?string $exceptionClass,
      public readonly string $normalizedMessage,
   ) {}

   public function add(LogEntry $entry, string $bucketKey): void
   {
      $this->count++;
      $this->channels[$entry->channel] = true;
      $this->bucketCounts[$bucketKey] = ($this->bucketCounts[$bucketKey] ?? 0) + 1;

      if ($this->firstSeen === null || $entry->loggedAt->lessThan($this->firstSeen)) {
         $this->firstSeen = $entry->loggedAt->copy();
      }

      if ($this->lastSeen === null || $entry->loggedAt->greaterThan($this->lastSeen)) {
         $this->lastSeen = $entry->loggedAt->copy();
      }

      if ($this->sample === null || mb_strlen($entry->message) > mb_strlen($this->sample->message)) {
         $this->sample = $entry;
      }
   }

   public function count(): int
   {
      return $this->count;
   }

   public function sample(): ?LogEntry
   {
      return $this->sample;
   }

   /**
    * @return list<string>
    */
   public function channels(): array
   {
      return array_keys($this->channels);
   }

   public function firstSeen(): Carbon
   {
      return $this->firstSeen ?? Carbon::now();
   }

   public function lastSeen(): Carbon
   {
      return $this->lastSeen ?? Carbon::now();
   }

   public function countInBucket(string $bucketKey): int
   {
      return $this->bucketCounts[$bucketKey] ?? 0;
   }

   /**
    * Anything logged without an exception — every Log::warning() — has only its
    * message to identify it. The normalised form is what carries into the
    * report: it is the very text the group was formed on, and its placeholders
    * already stand in for the values a raw line would expose.
    */
   public function title(): string
   {
      if ($this->exceptionClass !== null) {
         return class_basename($this->exceptionClass);
      }

      $message = trim($this->normalizedMessage);

      if ($message === '') {
         return $this->level->label();
      }

      return mb_strlen($message) > self::TITLE_LENGTH
         ? rtrim(mb_substr($message, 0, self::TITLE_LENGTH)).'…'
         : $message;
   }
}
