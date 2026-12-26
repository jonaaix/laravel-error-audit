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

   private const ERROR_CHART = 'errors.png';

   private const WARNING_CHART = 'warnings.png';

   public function __construct(public readonly AuditReport $report) {}

   public function envelope(): Envelope
   {
      return new Envelope(
         subject: $this->statusSubject(),
         using: $this->embedCharts(...),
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
         htmlString: $this->document(
            fn (string $png, string $name): string => 'cid:'.$name,
         ),
      );
   }

   /**
    * A browser has no message to resolve an embedded picture from, and mail
    * clients block data URIs. Only the rendered preview may use them.
    */
   public function render(): string
   {
      return $this->document(
         fn (string $png): string => 'data:image/png;base64,'.base64_encode($png),
      );
   }

   /**
    * @param  \Closure(string, string): string  $source
    */
   private function document(\Closure $source): string
   {
      $errors = $this->report->errorChartPng;
      $warnings = $this->report->warningChartPng;

      return (new ReportDocument(
         report: $this->report,
         detailedIssues: $this->detailedIssues(),
         errorChartSource: $errors === null ? null : $source($errors, self::ERROR_CHART),
         warningChartSource: $warnings === null ? null : $source($warnings, self::WARNING_CHART),
      ))->toHtml();
   }

   private function embedCharts(Email $message): void
   {
      $charts = array_filter([
         self::ERROR_CHART => $this->report->errorChartPng,
         self::WARNING_CHART => $this->report->warningChartPng,
      ]);

      foreach ($charts as $name => $png) {
         $message->embed($png, $name, 'image/png');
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
