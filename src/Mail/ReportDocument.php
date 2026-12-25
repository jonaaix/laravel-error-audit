<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Mail;

use Aaix\LaravelErrorAudit\Contracts\ChartRenderer;
use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\Sources\FailedJobsSource;
use CapeUi\Laravel\Mail\Badge;
use CapeUi\Laravel\Mail\Block;
use CapeUi\Laravel\Mail\Card;
use CapeUi\Laravel\Mail\CodeBlock;
use CapeUi\Laravel\Mail\Columns;
use CapeUi\Laravel\Mail\CompactList;
use CapeUi\Laravel\Mail\Document;
use CapeUi\Laravel\Mail\Header;
use CapeUi\Laravel\Mail\Heading;
use CapeUi\Laravel\Mail\Image;
use CapeUi\Laravel\Mail\ListRow;
use CapeUi\Laravel\Mail\StatTile;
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
      private readonly ?string $errorChartSource,
      private readonly ?string $warningChartSource,
   ) {}

   public function toHtml(): string
   {
      return (new Document(
         title: __('Error Audit').' · '.$this->report->applicationName,
         content: [
            new Header($this->report->applicationName, $this->period()),
            ...($this->report->isEmpty() ? $this->allClear() : $this->issues()),
         ],
         preheader: $this->preheader(),
         footer: $this->footer(),
      ))->toHtml();
   }

   /**
    * @return list<Block>
    */
   private function allClear(): array
   {
      return [new Text(__('No errors or warnings were logged during this period.'))];
   }

   /**
    * @return list<Block>
    */
   private function issues(): array
   {
      [$errors, $warnings] = $this->bySeverity($this->report->detailedIssues($this->detailedIssues));
      $remaining = $this->report->remainingIssues($this->detailedIssues);
      [$furtherErrors, $furtherWarnings] = $this->bySeverity(array_slice($remaining, 0, self::LISTED_ISSUES));
      $unlisted = count($remaining) - self::LISTED_ISSUES;

      return [
         new Columns($this->errorTile(), $this->warningTile()),
         ...$this->cards(__('Errors'), $errors),
         ...$this->cards(__('Warnings'), $warnings),
         ...$this->list(__('Further errors'), $furtherErrors),
         ...$this->list(__('Further warnings'), $furtherWarnings),
         ...($unlisted > 0 ? [new Text(__('and :count more', ['count' => number_format($unlisted)]))] : []),
      ];
   }

   private function errorTile(): StatTile
   {
      return $this->tile(
         __('Errors'),
         $this->report->errorCount,
         $this->report->errorTypeCount(),
         $this->report->errorPeak(),
         Variant::Danger,
         $this->chart($this->errorChartSource, __('Errors over time')),
      );
   }

   private function warningTile(): StatTile
   {
      return $this->tile(
         __('Warnings'),
         $this->report->warningCount,
         $this->report->warningTypeCount(),
         $this->report->warningPeak(),
         Variant::Warning,
         $this->chart($this->warningChartSource, __('Warnings over time')),
      );
   }

   private function tile(string $label, int $count, int $types, int $peak, Variant $variant, ?Image $chart): StatTile
   {
      if ($count === 0) {
         return new StatTile(0, $label);
      }

      $replace = ['types' => number_format($types), 'peak' => number_format($peak)];

      return new StatTile(
         number_format($count),
         $label,
         $this->report->isHourly()
            ? __(':types different, up to :peak per hour', $replace)
            : __(':types different, up to :peak per day', $replace),
         $variant,
         $chart,
      );
   }

   private function chart(?string $source, string $description): ?Image
   {
      return $source === null ? null : new Image($source, $description, ChartRenderer::WIDTH);
   }

   /**
    * @param  list<AuditedIssue>  $issues
    * @return list<Block>
    */
   private function cards(string $heading, array $issues): array
   {
      return $issues === [] ? [] : [new Heading($heading), ...array_map($this->card(...), $issues)];
   }

   private function card(AuditedIssue $issue): Card
   {
      return new Card(
         title: $issue->title,
         badge: new Badge($this->occurrences($issue), $issue->isError() ? Variant::Danger : Variant::Warning),
         content: [$issue->message, new CodeBlock(array_map($this->location(...), $issue->stackFrames))],
         footer: $this->channels($issue).' · '.$this->seen($issue),
      );
   }

   /**
    * @param  list<AuditedIssue>  $issues
    * @return list<Block>
    */
   private function list(string $title, array $issues): array
   {
      if ($issues === []) {
         return [];
      }

      $rows = array_map(
         fn (AuditedIssue $issue): ListRow => new ListRow(number_format($issue->group->count()), $issue->title, $this->channels($issue)),
         $issues,
      );

      return [new Card($title, content: [new CompactList($rows)])];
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

   private function occurrences(AuditedIssue $issue): string
   {
      $count = $issue->group->count();

      return trans_choice('{1}once|[2,*]:count times', $count, ['count' => number_format($count)]);
   }

   private function location(string $frame): string
   {
      return str_starts_with($frame, '[internal]') ? $frame : explode(' ', $frame)[0];
   }

   private function channels(AuditedIssue $issue): string
   {
      return implode(', ', array_map(
         fn (string $channel): string => $channel === FailedJobsSource::CHANNEL ? __('Failed job') : $channel,
         $issue->group->channels(),
      ));
   }

   private function seen(AuditedIssue $issue): string
   {
      $format = $this->report->isHourly() ? 'H:i' : 'd M, H:i';
      $first = $issue->group->firstSeen()->format($format);
      $last = $issue->group->lastSeen()->format($format);

      return $first === $last ? $first : $first.' – '.$last;
   }

   private function period(): string
   {
      $format = fn (Carbon $moment): string => $moment->format('d M Y, H:i');

      return __(':start to :end', [
         'start' => $format($this->report->periodStart),
         'end' => $format($this->report->periodEnd),
      ]);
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

      $sources = array_map(
         fn (string $channel): string => $channel === FailedJobsSource::CHANNEL ? __('failed jobs') : $channel,
         $this->report->channels,
      );

      return __('Read from :sources. Secrets are masked.', ['sources' => Arr::join($sources, ', ', ' '.__('and').' ')]);
   }
}
