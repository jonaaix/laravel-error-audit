<?php

declare(strict_types=1);

use Aaix\LaravelErrorAudit\Data\AuditedIssue;
use Aaix\LaravelErrorAudit\Data\IssueGroup;
use Aaix\LaravelErrorAudit\Data\LogEntry;
use Aaix\LaravelErrorAudit\Enums\ContextLevelEnum;
use Aaix\LaravelErrorAudit\Enums\LogLevelEnum;
use Aaix\LaravelErrorAudit\Grouping\IssueFingerprinter;
use Aaix\LaravelErrorAudit\Parsing\StackFrameNormaliser;
use Aaix\LaravelErrorAudit\Redaction\IssueRedactor;
use Aaix\LaravelErrorAudit\Redaction\LogRedactor;
use Illuminate\Support\Carbon;

function redactedIssue(
   string $message,
   ?string $exceptionClass = 'RuntimeException',
   array $frames = [],
   ContextLevelEnum $level = ContextLevelEnum::Full,
): AuditedIssue {
   $group = new IssueGroup('fp', LogLevelEnum::Error, $exceptionClass, (new IssueFingerprinter)->signature($message));

   $group->add(new LogEntry(
      loggedAt: Carbon::parse('2026-07-23 08:00:00'),
      level: LogLevelEnum::Error,
      channel: 'daily',
      environment: 'production',
      message: $message,
      exceptionClass: $exceptionClass,
      stackFrames: $frames,
   ));

   return (new IssueRedactor(new LogRedactor, new StackFrameNormaliser, $level))->redact($group);
}

it('masks secrets in the message before it reaches the report', function (): void {
   $issue = redactedIssue('Order for jane@example.com was rejected by the warehouse');

   expect($issue->title)->toBe('RuntimeException')
      ->and($issue->message)->toBe('Order for {email} was rejected by the warehouse');
});

it('withholds a message that is mostly secrets', function (): void {
   $issue = redactedIssue('password=hunter2hunter2hunter2');

   expect($issue->message)->toBe('Message hidden because most of it was masked.');
});

it('names an entry without an exception after its masked message and does not repeat it', function (): void {
   $issue = redactedIssue('No shipping option for jane@example.com', exceptionClass: null);

   expect($issue->title)->toBe('No shipping option for {email}')
      ->and($issue->message)->toBeNull();
});

it('keeps the full message when it is too long for a title', function (): void {
   $message = trim(str_repeat('no shipping option ', 10));
   $issue = redactedIssue($message, exceptionClass: null);

   expect($issue->title)->toEndWith('…')
      ->and($issue->message)->toBe($message);
});

it('cuts a message that would flood the report', function (): void {
   expect(mb_strlen(redactedIssue(str_repeat('very long ', 500))->message))->toBeLessThanOrEqual(501);
});

it('shows application frames instead of the framework frames around them', function (): void {
   $issue = redactedIssue('Boom', frames: [
      'vendor/laravel/framework/src/Connection.php:838 Connection->run()',
      'app/Services/One.php:1 One->run()',
      'app/Services/Two.php:2 Two->run()',
      'app/Services/Three.php:3 Three->run()',
      'app/Services/Four.php:4 Four->run()',
   ]);

   expect($issue->stackFrames)->toBe([
      'app/Services/One.php:1 One->run()',
      'app/Services/Two.php:2 Two->run()',
      'app/Services/Three.php:3 Three->run()',
   ]);
});

it('names a line once when only framework frames separate its repetitions', function (): void {
   $issue = redactedIssue('Undefined variable $title', 'ErrorException', [
      'app/Pages/ProductDetailProps.php:220',
      'vendor/laravel/framework/src/HandleExceptions.php:267 HandleExceptions->handleError()',
      'app/Pages/ProductDetailProps.php:220 HandleExceptions->{closure}()',
      'app/Pages/ProductDetailProps.php:57 ProductDetailProps->description()',
      'app/Pages/ProductDetail.php:18 ProductDetailProps->toArray()',
   ]);

   expect($issue->stackFrames)->toBe([
      'app/Pages/ProductDetailProps.php:220',
      'app/Pages/ProductDetailProps.php:57 ProductDetailProps->description()',
      'app/Pages/ProductDetail.php:18 ProductDetailProps->toArray()',
   ]);
});

it('names a line once when a closure and its call share it further down the trace', function (): void {
   $issue = redactedIssue('Boom', frames: [
      'app/Queries/Lookup.php:282 Lookup->load()',
      'app/Queries/Lookup.php:196 Lookup->{closure}()',
      'vendor/laravel/framework/src/Collection.php:810 array_map()',
      'app/Queries/Lookup.php:196 Collection->mapWithKeys()',
      'app/Queries/Lookup.php:19 Lookup->all()',
   ]);

   expect($issue->stackFrames)->toBe([
      'app/Queries/Lookup.php:282 Lookup->load()',
      'app/Queries/Lookup.php:196 Lookup->{closure}()',
      'app/Queries/Lookup.php:19 Lookup->all()',
   ]);
});

it('keeps a line that comes back after another one', function (): void {
   $frames = ['app/Tree.php:10 Tree->walk()', 'app/Tree.php:20 Tree->visit()', 'app/Tree.php:10 Tree->walk()'];

   expect(redactedIssue('Boom', frames: $frames)->stackFrames)->toBe($frames);
});

it('falls back to the first frames when none belongs to the application', function (): void {
   expect(redactedIssue('Boom', frames: ['vendor/a.php:1 A->run()'])->stackFrames)->toBe(['vendor/a.php:1 A->run()']);
});

it('shows only what the context level allows', function (): void {
   $frames = ['app/Services/One.php:1 One->run()'];
   $messageOnly = redactedIssue('Boom', frames: $frames, level: ContextLevelEnum::MessageOnly);
   $classOnly = redactedIssue('Boom', frames: $frames, level: ContextLevelEnum::ClassOnly);

   expect($messageOnly->message)->toBe('Boom')
      ->and($messageOnly->stackFrames)->toBeEmpty()
      ->and($classOnly->message)->toBeNull()
      ->and($classOnly->stackFrames)->toBeEmpty();
});
