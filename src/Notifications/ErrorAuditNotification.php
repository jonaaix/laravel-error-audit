<?php

declare(strict_types=1);

namespace Aaix\LaravelErrorAudit\Notifications;

use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\AuditReport;
use Aaix\LaravelErrorAudit\ErrorAudit;
use Aaix\LaravelErrorAudit\Mail\ErrorAuditMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ErrorAuditNotification extends Notification
{
   use Queueable;

   public function __construct(public readonly AuditReport $report) {}

   /**
    * @return list<string>
    */
   public function via(object $notifiable): array
   {
      return app(ErrorAudit::class)->notificationChannels();
   }

   public function toMail(object $notifiable): ErrorAuditMail
   {
      $errorAudit = app(ErrorAudit::class);
      $mail = new ErrorAuditMail($this->report);

      $sender = $errorAudit->sender();

      if ($sender['address'] !== null) {
         $mail->from($sender['address'], $sender['name']);
      }

      $mailer = $errorAudit->value('mailer');

      if ($mailer !== null) {
         $mail->mailer($mailer);
      }

      $this->applyRecipients($mail, $notifiable);

      $errorAudit->callSendingCallbacks($mail, $this->report);

      return $mail;
   }

   /**
    * When toMail() returns a Mailable, Laravel's MailChannel sends it as-is
    * and never applies the notifiable's mail route — the recipients have to be
    * copied onto the mailable here, or the message leaves without a "To".
    */
   private function applyRecipients(ErrorAuditMail $mail, object $notifiable): void
   {
      if ($mail->to !== [] || ! method_exists($notifiable, 'routeNotificationFor')) {
         return;
      }

      $route = $notifiable->routeNotificationFor('mail', $this);

      foreach ((array) $route as $address => $name) {
         is_string($address)
            ? $mail->to($address, is_string($name) ? $name : null)
            : $mail->to($name);
      }
   }

   /**
    * Everything a custom channel needs to render the report its own way.
    *
    * @return array<string, mixed>
    */
   public function toArray(object $notifiable): array
   {
      return [
         'application' => $this->report->applicationName,
         'period_start' => $this->report->periodStart->toIso8601String(),
         'period_end' => $this->report->periodEnd->toIso8601String(),
         'errors' => $this->report->errorCount,
         'warnings' => $this->report->warningCount,
         'issue_types' => $this->report->issueTypeCount(),
         'issues' => array_map(fn (AuditedIssue $issue): array => [
            'title' => $issue->title,
            'level' => $issue->group->level->value,
            'count' => $issue->group->count(),
            'message' => $issue->message,
            'stack_frames' => $issue->stackFrames,
            'channels' => $issue->group->channels(),
            'first_seen' => $issue->group->firstSeen()->toIso8601String(),
            'last_seen' => $issue->group->lastSeen()->toIso8601String(),
         ], $this->report->issues),
      ];
   }
}
