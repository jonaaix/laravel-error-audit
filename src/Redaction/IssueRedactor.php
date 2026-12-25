<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Redaction;

use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\IssueGroup;
use Aaix\LaravelErrorAudit\Enums\ContextLevelEnum;
use Aaix\LaravelErrorAudit\Parsing\StackFrameNormaliser;
use Illuminate\Support\Str;

class IssueRedactor
{
   private const TITLE_LENGTH = 100;

   private const MESSAGE_LENGTH = 500;

   private const REDACTED_LENGTH = 10000;

   private const STACK_FRAMES = 3;

   public function __construct(
      private readonly LogRedactor $redactor,
      private readonly StackFrameNormaliser $frames,
      private readonly ContextLevelEnum $contextLevel,
   ) {}

   public function redact(IssueGroup $group): AuditedIssue
   {
      $message = $this->message($group);

      if ($group->exceptionClass !== null) {
         return $this->issue($group, $group->title(), $message);
      }

      if ($message === null || $message->shouldDiscard) {
         return $this->issue($group, $this->signatureTitle($group), $message);
      }

      $title = Str::limit(Str::squish($message->text), self::TITLE_LENGTH, '…');

      return $title === $message->text
         ? $this->issue($group, $title, null)
         : $this->issue($group, $title, $message);
   }

   private function issue(IssueGroup $group, string $title, ?RedactionResult $message): AuditedIssue
   {
      return new AuditedIssue(
         group: $group,
         title: $title,
         message: $message === null ? null : $this->visibleText($message),
         stackFrames: $this->stackFrames($group),
      );
   }

   private function message(IssueGroup $group): ?RedactionResult
   {
      $message = trim($group->sample()?->message ?? '');

      if ($message === '' || ! $this->contextLevel->includesMessage()) {
         return null;
      }

      return $this->redactor->redact(mb_substr($message, 0, self::REDACTED_LENGTH));
   }

   private function visibleText(RedactionResult $message): string
   {
      return $message->shouldDiscard
         ? __('Message hidden because most of it was masked.')
         : Str::limit($message->text, self::MESSAGE_LENGTH, '…');
   }

   private function signatureTitle(IssueGroup $group): string
   {
      $signature = $this->redactor->redact($group->title());

      return $signature->shouldDiscard ? $group->level->label() : $signature->text;
   }

   /**
    * @return list<string>
    */
   private function stackFrames(IssueGroup $group): array
   {
      if (! $this->contextLevel->includesStackFrames()) {
         return [];
      }

      $frames = $group->sample()?->stackFrames ?? [];
      $applicationFrames = array_values(array_filter($frames, $this->frames->isApplicationFrame(...)));

      return array_slice(
         $this->frames->withoutRepeatedLines($applicationFrames !== [] ? $applicationFrames : $frames),
         0,
         self::STACK_FRAMES,
      );
   }
}
