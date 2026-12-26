<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Mail;

use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Sources\FailedJobsSource;
use CapeUi\Laravel\Mail\Badge;
use CapeUi\Laravel\Mail\Block;
use CapeUi\Laravel\Mail\CodeBlock;
use CapeUi\Laravel\Mail\CompactList;
use CapeUi\Laravel\Mail\Document;
use CapeUi\Laravel\Mail\Header;
use CapeUi\Laravel\Mail\Image;
use CapeUi\Laravel\Mail\ListEntry;
use CapeUi\Laravel\Mail\ListGroup;
use CapeUi\Laravel\Mail\ListRow;
use CapeUi\Laravel\Mail\StatList;
use CapeUi\Laravel\Mail\StatRow;
use CapeUi\Laravel\Mail\Text;
use CapeUi\Laravel\Mail\Variant;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

final class ReportDocument
{
   private const LISTED_ISSUES = 100;

   private const PREHEADER_ISSUES = 3;

   public function __construct(
      private readonly AuditReport $report,
      private readonly int $detailedIssues,
      private readonly ?string $chartSource,
   ) {}

   public function toHtml(): string
   {
      return (new Document(
         title: __('Error Audit').' · '.$this->report->applicationName,
         content: [
            $this->header(),
            ...($this->report->isEmpty() ? $this->allClear() : $this->issues()),
         ],
         preheader: $this->preheader(),
         footer: $this->footer(),
         compact: true,
      ))->toHtml();
   }

   private function header(): Header
   {
      $days = $this->report->periodDays();
      $format = fn (Carbon $moment): string => $moment->format('d.m.Y H:i');

      return new Header(
         implode(' – ', [
            __('Laravel Error Audit'),
            $this->report->periodEnd->format('d.m.Y'),
            str_replace(' ', "\u{A0}", trans_choice('{1}:count day|[2,*]:count days', $days, ['count' => $days])),
         ]),
         $this->report->applicationName.' · '.$format($this->report->periodStart).' – '.$format($this->report->periodEnd),
      );
   }

   /**
    * @return list<Block>
    */
   private function allClear(): array
   {
      return [new Text(__('No errors or warnings were logged during this period.'))];
   }

   /**
    * @return list<Block|null>
    */
   private function issues(): array
   {
      $remaining = $this->report->remainingIssues($this->detailedIssues);
      [$errors, $warnings] = $this->bySeverity(array_slice($remaining, 0, self::LISTED_ISSUES));
      $unlisted = count($remaining) - self::LISTED_ISSUES;

      return [
         new StatList([
            $this->statRow(__('ERRORS'), $this->report->errorCount, $this->report->errorTypeCount(), Variant::Danger),
            $this->statRow(__('WARNINGS'), $this->report->warningCount, $this->report->warningTypeCount(), Variant::Warning),
         ]),
         $this->chart(),
         ...$this->channelGroups(),
         $this->furtherIssues(__('FURTHER ERRORS'), $errors),
         $this->furtherIssues(__('FURTHER WARNINGS'), $warnings),
         $unlisted > 0 ? new Text(__('and :count more', ['count' => number_format($unlisted)])) : null,
      ];
   }

   private function statRow(string $label, int $count, int $types, Variant $variant): StatRow
   {
      return new StatRow(
         number_format($count),
         $label,
         $types === 0 ? null : trans_choice('{1}:count type|[2,*]:count types', $types, ['count' => number_format($types)]),
         $count === 0 ? Variant::Neutral : $variant,
      );
   }

   private function chart(): ?Image
   {
      return $this->chartSource === null
         ? null
         : new Image($this->chartSource, __('Errors and warnings over time'), ChartRenderer::WIDTH);
   }

   /**
    * @return list<ListGroup>
    */
   private function channelGroups(): array
   {
      $issuesByChannel = $this->issuesByChannel();

      if (count($issuesByChannel) === 1) {
         $channel = (string) array_key_first($issuesByChannel);

         return [$this->group(__('ISSUES'), $this->channelName($channel), $issuesByChannel[$channel])];
      }

      return array_map(
         fn (string|int $channel, array $issues): ListGroup => $channel === FailedJobsSource::CHANNEL
            ? $this->group(__('QUEUE'), __('failed jobs'), $issues)
            : $this->group(mb_strtoupper((string) $channel), __('log channel'), $issues),
         array_keys($issuesByChannel),
         $issuesByChannel,
      );
   }

   /**
    * An issue logged on several channels appears once, under the first of them.
    *
    * @return array<array-key, list<AuditedIssue>>
    */
   private function issuesByChannel(): array
   {
      $groups = [];

      foreach ($this->report->detailedIssues($this->detailedIssues) as $issue) {
         $groups[$issue->group->channels()[0]][] = $issue;
      }

      $failedJobs = Arr::pull($groups, FailedJobsSource::CHANNEL);

      return $failedJobs === null ? $groups : [...$groups, FailedJobsSource::CHANNEL => $failedJobs];
   }

   /**
    * @param  list<AuditedIssue>  $issues
    */
   private function group(string $title, string $detail, array $issues): ListGroup
   {
      return new ListGroup($title, array_map($this->entry(...), $issues), $detail, $this->issueCount($issues));
   }

   private function entry(AuditedIssue $issue): ListEntry
   {
      return new ListEntry(
         title: $issue->title,
         badge: new Badge($issue->group->level->label(), $issue->isError() ? Variant::Danger : Variant::Warning),
         detail: $this->seen($issue),
         count: $this->occurrences($issue),
         content: [$issue->message, new CodeBlock(array_map($this->location(...), $issue->stackFrames))],
      );
   }

   /**
    * @param  list<AuditedIssue>  $issues
    */
   private function furtherIssues(string $title, array $issues): ?ListGroup
   {
      if ($issues === []) {
         return null;
      }

      $rows = array_map(
         fn (AuditedIssue $issue): ListRow => new ListRow(
            $this->occurrences($issue),
            $issue->title,
            implode(', ', array_map($this->channelName(...), $issue->group->channels())),
         ),
         $issues,
      );

      return new ListGroup($title, [new CompactList($rows)], note: $this->issueCount($issues));
   }

   /**
    * @param  list<AuditedIssue>  $issues
    * @return array{0: list<AuditedIssue>, 1: list<AuditedIssue>}
    */
   private function bySeverity(array $issues): array
   {
      [$errors, $warnings] = Arr::partition($issues, fn (AuditedIssue $issue): bool => $issue->isError());

      return [array_values($errors), array_values($warnings)];
   }

   /**
    * @param  list<AuditedIssue>  $issues
    */
   private function issueCount(array $issues): string
   {
      return trans_choice('{1}:count issue|[2,*]:count issues', count($issues), ['count' => count($issues)]);
   }

   private function occurrences(AuditedIssue $issue): string
   {
      return '×'.number_format($issue->group->count());
   }

   private function location(string $frame): string
   {
      return str_starts_with($frame, '[internal]') ? $frame : explode(' ', $frame)[0];
   }

   private function channelName(string $channel): string
   {
      return $channel === FailedJobsSource::CHANNEL ? __('failed jobs') : $channel;
   }

   private function seen(AuditedIssue $issue): string
   {
      $lastSeen = __('last seen :time', [
         'time' => $issue->group->lastSeen()->format($this->report->periodDays() === 1 ? 'H:i' : 'd.m. H:i'),
      ]);
      $otherChannels = array_map($this->channelName(...), array_slice($issue->group->channels(), 1));

      return $otherChannels === []
         ? $lastSeen
         : __('also in :channels', ['channels' => implode(', ', $otherChannels)]).' · '.$lastSeen;
   }

   private function preheader(): string
   {
      return implode(', ', array_map(
         fn (AuditedIssue $issue): string => $issue->title.' '.$this->occurrences($issue),
         $this->report->detailedIssues(self::PREHEADER_ISSUES),
      ));
   }

   private function footer(): ?string
   {
      if ($this->report->isEmpty()) {
         return null;
      }

      return __('Read from :sources. Secrets are masked.', [
         'sources' => Arr::join(array_map($this->channelName(...), $this->report->channels), ', ', ' '.__('and').' '),
      ]);
   }
}
