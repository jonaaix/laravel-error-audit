<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Mail;

use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\ErrorAudit;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Email;

class ErrorAuditMail extends Mailable
{
   use Queueable, SerializesModels;

   private const CHART = 'chart.png';

   public function __construct(public readonly AuditReport $report) {}

   public function envelope(): Envelope
   {
      return new Envelope(
         subject: $this->statusSubject(),
         using: $this->embedChart(...),
      );
   }

   public function content(): Content
   {
      $detailedIssues = $this->detailedIssues();

      return new Content(
         text: 'error-audit::mail.report-text',
         with: [
            'report' => $this->report,
            'detailedIssues' => $this->report->detailedIssues($detailedIssues),
            'remainingIssues' => $this->report->remainingIssues($detailedIssues),
         ],
         htmlString: $this->document('cid:'.self::CHART),
      );
   }

   /**
    * A browser has no message to resolve an embedded picture from, and mail
    * clients block data URIs. Only the rendered preview may use them.
    */
   public function render(): string
   {
      return $this->document('data:image/png;base64,'.base64_encode((string) $this->report->chartPng));
   }

   private function document(string $chartSource): string
   {
      return (new ReportDocument(
         report: $this->report,
         detailedIssues: $this->detailedIssues(),
         chartSource: $this->report->chartPng === null ? null : $chartSource,
      ))->toHtml();
   }

   private function embedChart(Email $message): void
   {
      if ($this->report->chartPng !== null) {
         $message->embed($this->report->chartPng, self::CHART, 'image/png');
      }
   }

   private function detailedIssues(): int
   {
      return max(0, (int) app(ErrorAudit::class)->value('detailed_issues', 20));
   }

   /**
    * The subject line is the only part of the report that is read on a lock
    * screen: the "Audit" keyword up front so the mail is spotted in a stacked
    * inbox, then the date so same-day reports sort at a glance, then the two
    * counts that matter, then which application is talking.
    */
   private function statusSubject(): string
   {
      return sprintf(
         '%s %s — %s · %s — %s',
         __('Audit'),
         $this->report->periodEnd->format('d.m.'),
         __(':count ERRORS', ['count' => number_format($this->report->errorCount, 0, ',', '.')]),
         __(':count WARNINGS', ['count' => number_format($this->report->warningCount, 0, ',', '.')]),
         $this->report->applicationName,
      );
   }
}
