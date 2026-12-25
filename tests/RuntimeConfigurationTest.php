<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Data\IssueGroup;
use Aaix\LaravelErrorAudit\Enums\ContextLevelEnum;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Aaix\LaravelErrorAudit\ErrorAudit;
use Aaix\LaravelErrorAudit\Facades\ErrorAudit as ErrorAuditFacade;
use Aaix\LaravelErrorAudit\Notifications\ErrorAuditNotification;
use Aaix\LaravelErrorAudit\Services\ErrorAuditDispatcher;
use Aaix\LaravelErrorAudit\Tests\ErrorAuditReportFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

it('prefers a runtime resolver over the config file', function (): void {
   config()->set('error-audit.period', '12 hours');

   ErrorAuditFacade::periodUsing(fn (): string => '48 hours');

   expect(app(ErrorAudit::class)->value('period'))->toBe('48 hours');
});

it('falls back to config when a resolver returns null', function (): void {
   config()->set('error-audit.period', '12 hours');

   ErrorAuditFacade::periodUsing(fn () => null);

   expect(app(ErrorAudit::class)->value('period'))->toBe('12 hours');
});

it('resolves any configuration key by name', function (): void {
   ErrorAuditFacade::resolveUsing('queue.timeout', fn (): int => 3);

   expect(app(ErrorAudit::class)->value('queue.timeout'))->toBe(3);
});

it('is asked again on every read, so a changed setting takes effect at once', function (): void {
   $current = 'first';

   ErrorAuditFacade::periodUsing(function () use (&$current): string {
      return $current;
   });

   expect(app(ErrorAudit::class)->value('period'))->toBe('first');

   $current = 'second';

   expect(app(ErrorAudit::class)->value('period'))->toBe('second');
});

it('takes recipients from a resolver', function (): void {
   ErrorAuditFacade::recipientsUsing(fn (): array => ['ops@example.com', 'lead@example.com']);

   expect(app(ErrorAudit::class)->recipients())->toBe(['ops@example.com', 'lead@example.com']);
});

it('accepts a comma separated recipient string', function (): void {
   ErrorAuditFacade::recipientsUsing(fn (): string => 'a@example.com, b@example.com');

   expect(app(ErrorAudit::class)->recipients())->toBe(['a@example.com', 'b@example.com']);
});

it('resolves the context level through the same mechanism', function (): void {
   ErrorAuditFacade::contextLevelUsing(fn (): string => 'class_only');

   expect(app(ErrorAudit::class)->contextLevel())->toBe(ContextLevelEnum::ClassOnly);
});

it('resolves the minimum level, enum or string alike', function (mixed $given): void {
   ErrorAuditFacade::minimumLevelUsing(fn () => $given);

   expect(app(ErrorAudit::class)->minimumLevel())->toBe(LogLevelEnum::Error);
})->with(['error', LogLevelEnum::Error]);

it('adds redaction patterns at runtime', function (): void {
   ErrorAuditFacade::redactUsing(fn (): array => ['/\bCUST-\d+\b/' => '{customer}']);

   $redacted = app(Aaix\LaravelErrorAudit\Redaction\LogRedactor::class)
      ->redact('order for CUST-4711 failed');

   expect($redacted->text)->toBe('order for {customer} failed');
});

it('drops filtered issues from the report', function (): void {
   ErrorAuditFacade::filterIssues(
      fn (IssueGroup $group): bool => $group->exceptionClass !== 'NotFoundHttpException'
   );

   $groups = app(ErrorAudit::class)->applyIssueFilters([
      ErrorAuditReportFactory::group('keep', 'RedisException', 2),
      ErrorAuditReportFactory::group('drop', 'NotFoundHttpException', 900),
   ]);

   expect($groups)->toHaveCount(1)
      ->and($groups[0]->exceptionClass)->toBe('RedisException');
});

it('delivers the report as a notification', function (): void {
   Notification::fake();

   ErrorAuditFacade::recipientsUsing(fn (): array => ['ops@example.com']);

   app(ErrorAuditDispatcher::class)->send(ErrorAuditReportFactory::report());

   Notification::assertSentTo(
      new AnonymousNotifiable,
      ErrorAuditNotification::class,
      fn ($notification, $channels, $notifiable): bool => $notifiable->routes['mail'] === ['ops@example.com']
         && $channels === ['mail'],
   );
});

it('routes the report to whatever notifiable the application names', function (): void {
   Notification::fake();

   $team = Notification::route('slack', 'https://hooks.example.test/abc');

   ErrorAuditFacade::notifiableUsing(fn () => $team);
   ErrorAuditFacade::channelsUsing(fn (): array => ['slack']);

   app(ErrorAuditDispatcher::class)->send(ErrorAuditReportFactory::report());

   Notification::assertSentTo(
      new AnonymousNotifiable,
      ErrorAuditNotification::class,
      fn ($notification, $channels): bool => $channels === ['slack'],
   );
});

it('hands a custom channel the full report as data', function (): void {
   $payload = (new ErrorAuditNotification(ErrorAuditReportFactory::report()))
      ->toArray(new AnonymousNotifiable);

   expect($payload['application'])->toBe('Acme IMS')
      ->and($payload['errors'])->toBe(526)
      ->and($payload['issues'][0])->toHaveKeys(['title', 'level', 'count', 'message', 'stack_frames', 'channels']);
});

it('lets the application adjust the mail before it goes out', function (): void {
   ErrorAuditFacade::sending(function ($mail): void {
      $mail->cc('archive@example.com');
   });

   $mail = (new ErrorAuditNotification(ErrorAuditReportFactory::report()))
      ->toMail(new AnonymousNotifiable);

   expect($mail->cc)->toContain(['name' => null, 'address' => 'archive@example.com']);
});

it('applies the resolved sender to the mail', function (): void {
   ErrorAuditFacade::senderUsing(fn (): array => [
      'address' => 'audit@example.com',
      'name' => 'Nightly Audit',
   ]);

   $mail = (new ErrorAuditNotification(ErrorAuditReportFactory::report()))
      ->toMail(new AnonymousNotifiable);

   expect($mail->from)->toContain(['name' => 'Nightly Audit', 'address' => 'audit@example.com']);
});

it('puts the configured recipients on the mailable itself', function (): void {
   // MailChannel sends a returned Mailable as-is and never applies the mail
   // route, so the addresses must land on the mailable in toMail().
   $notifiable = Notification::route('mail', ['ops@example.com', 'lead@example.com']);

   $mail = (new ErrorAuditNotification(ErrorAuditReportFactory::report()))
      ->toMail($notifiable);

   expect($mail->hasTo('ops@example.com'))->toBeTrue()
      ->and($mail->hasTo('lead@example.com'))->toBeTrue();
});

it('carries a name given alongside a routed address', function (): void {
   $notifiable = Notification::route('mail', ['ops@example.com' => 'Ops Team']);

   $mail = (new ErrorAuditNotification(ErrorAuditReportFactory::report()))
      ->toMail($notifiable);

   expect($mail->hasTo('ops@example.com'))->toBeTrue()
      ->and($mail->to)->toContain(['name' => 'Ops Team', 'address' => 'ops@example.com']);
});

it('refuses to guess when nothing says where the report should go', function (): void {
   config()->set('error-audit.recipients', []);

   app(ErrorAudit::class)->notifiable();
})->throws(RuntimeException::class, 'no recipients');

function emptyAuditReport(): \Aaix\LaravelErrorAudit\Data\AuditReport
{
   return new \Aaix\LaravelErrorAudit\Data\AuditReport(
      applicationName: 'Acme IMS',
      periodStart: \Illuminate\Support\Carbon::parse('2026-07-22 07:00:00'),
      periodEnd: \Illuminate\Support\Carbon::parse('2026-07-23 07:00:00'),
      issues: [],
      timeline: [],
      channels: [],
      errorCount: 0,
      warningCount: 0,
   );
}

it('sends no mail when there is nothing to report', function (): void {
   Notification::fake();
   config()->set('error-audit.recipients', ['ops@example.com']);

   $sent = app(ErrorAuditDispatcher::class)->send(emptyAuditReport());

   expect($sent)->toBeFalse();
   Notification::assertNothingSent();
});

it('sends the all-clear heartbeat when the application opts in', function (): void {
   Notification::fake();
   config()->set('error-audit.recipients', ['ops@example.com']);
   config()->set('error-audit.send_empty_reports', true);

   $sent = app(ErrorAuditDispatcher::class)->send(emptyAuditReport());

   expect($sent)->toBeTrue();
   Notification::assertSentTo(new AnonymousNotifiable, ErrorAuditNotification::class);
});
