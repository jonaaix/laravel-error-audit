# Changelog

All notable changes to `aaix/laravel-error-audit` are documented here.

## [2.2.0] - 2026-12-26

### Changed

- The mail is compact again and laid out like 1.x: one slim row each for errors
  and warnings, one full-width chart for both, and the issues right below on the
  same surface, grouped by log channel. The subject, the configuration and what
  an issue shows, its masked message and first stack lines, stay as they are.
- The chart's axes count in whole, distinct steps, and the shades in a bar tell
  different issues apart. A level nothing was logged on has no axis and only a slim row.
- `ChartRenderer::render()` draws errors and warnings into one picture, and
  `AuditReport` carries it as `chartPng` instead of `errorChartPng` and
  `warningChartPng`. This only affects a renderer of your own.

## [2.1.1] - 2026-12-26

### Fixed

- The subject has its 1.x format again, such as
  `Audit 23.07. — 53 ERRORS · 82 WARNINGS — Acme IMS`. Version 2.0.0 had changed
  it, so reports no longer lined up in the inbox and mail rules could miss them.

## [2.1.0] - 2026-12-26

### Added

- `timezone` sets the timezone the report shows its times in: the period, the
  date in the subject, the charts and when an issue was seen. Left `null`, it is
  the application's own, as before. Config files published earlier work without
  the key.

### Fixed

- A log line written with its own UTC offset is shown and charted in the
  report's timezone, no longer in the one it was written in.

## [2.0.2] - 2026-12-25

### Fixed

- An issue still named a line twice when only framework frames separated the two
  mentions, as with a PHP warning in application code that Laravel turns into an
  `ErrorException`, or a closure on the same line as its call.

## [2.0.1] - 2026-12-25

### Fixed

- An issue no longer names the same line twice when a PHP function threw, such
  as `Redis->select()`. The repeated line took the place of a stack frame.

## [2.0.0] - 2026-12-25

### Removed

- **Breaking.** The AI analysis, with everything that belonged to it: urgency,
  category, cause and suggestion, the cost and token budgets, and the
  dependencies `laravel/ai` and `aaix/laravel-ai-costs`. The package calls no
  outside service any more.
- **Breaking.** The command `error-audit:preview`, the option `--refresh` of
  `error-audit:send`, and `?prompts=1` and `?refresh=1` on the preview route.

### Added

- Each issue shows its masked error message and up to three application frames
  of its stack trace. The line that threw leads them; PHP's own trace leaves it
  out.
- `detailed_issues` limits how many issues get a card, 20 by default. The others
  follow as one line each, so Gmail does not cut the mail off.

### Changed

- **Breaking.** The mail is redesigned: the number of errors and warnings in two
  tiles, each with its own chart, then one card per issue, errors first. Its
  HTML is put together from the mail blocks of `cape-ui/laravel-php`, which is a
  new dependency; the HTML mail is no longer a Blade view.
- The charts are transparent PNGs, so dark mode no longer shows a white box.
- The subject leads with the two numbers.

### Fixed

- `GenerateErrorAuditJob` declares its `$timeout`. Setting it from the
  constructor created a dynamic property, which PHP 8.2+ logs as a deprecation
  on every run.

### Migration from 1.x

- Scheduled calls: drop `--refresh` from `error-audit:send`. Everything else
  about the command stays.
- `config/error-audit.php`: delete the sections `ai` and `cache` and the keys
  `chart.width` and `chart.height`. Left in place they are ignored. All other
  keys keep their names and meaning; `detailed_issues` is new.
- `ErrorAudit::providerUsing()` and `ErrorAudit::modelUsing()` are gone; remove
  the calls.
- Remove `laravel/ai` and `aaix/laravel-ai-costs` from your own `composer.json`
  if nothing else uses them, along with the provider's API key.
- Delete the views published with `error-audit-views`. The HTML views have no
  effect any more, and a plain text view from 1.x breaks the mail because it
  reads data that is gone. The plain text view can be published again.
- Custom notification channels: `toArray()` no longer carries `status` and
  `analysis_cost_usd`, and an issue now has the keys `title`, `level`, `count`,
  `message`, `stack_frames`, `channels`, `first_seen` and `last_seen`.
- Code using the classes directly: `AuditReport`, `AuditedIssue`, `IssueGroup`,
  `ChartRenderer` and `AuditProgress` have new signatures.

## [1.9.1] - 2026-08-29

### Fixed

- The preview no longer dies on a cached report it cannot load. An entry
  written before a deploy comes back as an incomplete class and reached
  `ErrorAuditMail` as a `TypeError`; it now counts as a cache miss and the
  report is rebuilt.

## [1.9.0] - 2026-08-27

### Removed

- **Breaking.** The comparison against the preceding period is gone, with
  everything it fed. A report now describes its own window and nothing else.
  Dropped: `AuditReport::$previousErrorCount`, `$previousWarningCount`,
  `errorDeltaPercent()`, `warningDeltaPercent()`, `newIssueTypeCount()`;
  `AuditedIssue::$isNew`, `$previousCount`, `deltaPercent()`; the
  `$previousGroups` argument of `IssueAnalyzer::analyse()`; the `NEW` badge and
  the ▲/▼ change rates in both mail variants; `new_issue_types` and `is_new`
  from the notification payload.
- The second pass over the log files that this required. A run now parses each
  log once instead of twice.

### Migration

- Code constructing `AuditReport` or `AuditedIssue` directly must drop the
  removed arguments. Consumers of the notification payload lose
  `new_issue_types` and the per-issue `is_new` key; nothing replaces them.

## [1.8.0] - 2026-08-27

### Fixed

- The preceding period is read again. `previousPeriod()` measured the window
  with the later moment as the receiver, and Carbon returns a signed
  difference — so every window measured negative, the length guard rejected it,
  and no previous window was ever collected. Every issue was therefore flagged
  `NEW`, no issue carried a previous count, and the mail showed no trend.
- Issues without an exception class are named after their message instead of
  their log level. Anything from `Log::warning()` was titled "WARNING", the same
  word the level badge already carries, leaving the card with no identifying
  text once the AI analysis did not run.
- The mail names the actual reason an issue went unanalysed. It stated "beyond
  the analysis budget" for all four causes, so a report with AI switched off or
  a failing provider claimed a budget overrun on every card. `AuditedIssue` now
  carries the `AnalysisOutcomeEnum` the analysis produced.
- A serialised payload no longer splits one failure into a group per variant.
  The timestamp pattern matched trailing non-whitespace, which in JSON — no
  space after a timestamp — swallowed the rest of the payload and unbalanced its
  quotes, leaving volatile values in the signature. The timestamp tail is now
  matched explicitly.
- Dropped the `imagedestroy()` call in `GdChartRenderer`, deprecated as of PHP
  8.5 and without effect since PHP 8.0. It emitted a deprecation notice on every
  report — into the very log the next report reads.

### Changed

- `AuditedIssue::__construct()` takes a required `outcome` argument. This only
  affects code constructing the object directly; the analysis fills it in.
- With AI analysis switched off, the console now reports each issue with the
  `Disabled` outcome instead of passing over it silently.

## [1.7.1] - 2026-08-13

### Changed

- The audit mail subject now leads with the keyword "Audit" before the date, so
  the report is easier to spot in a stacked inbox. Localise it via the standard
  translation layer (`__('Audit')`) if you want a translated keyword.

## [1.7.0] - 2026-08-03

### Added

- `ai.max_daily_cost_usd`: a money budget for the analysis, and the new
  default (`1.00`). It sums what the provider actually billed, accumulated
  per calendar day across every run, and stops new requests once spent —
  skipped issues stay in the report with their counts and are analysed on a
  later day.

### Changed

- The default analysis budget is now denominated in money: `max_daily_cost_usd`
  defaults to `1.00`, while the structural caps `max_issues_per_run` and
  `max_input_tokens` default to `null` (off). Every cap is optional — `null`
  disables it, set caps all apply together. Applications with a published
  config keep their configured values.

## [1.6.3] - 2026-07-27

### Fixed

- The analysis footnote lost its token line on fully cached runs and ran its
  sentences together without spaces. It is now assembled as one string shared
  by both mail variants: the token line always appears when a budget exists
  (reading "~0 of 40,000 tokens" when everything came from cache), with a
  proper space between every sentence.

## [1.6.2] - 2026-07-27

### Fixed

- The report footer counted only freshly requested analyses, so a fully
  cached run read "0 of 25 issue types analysed by AI" — plainly wrong. A
  cached assessment is an analysed issue; the count now covers every issue
  carrying an assessment, and the stated cost is the sum of what those
  assessments truly cost, whether paid this run or on an earlier one.

### Changed

- The chart carries two value axes: errors on the left in red, warnings on the
  right in amber, each scaled to its own tallest stack. A day with 49 errors
  no longer flatlines beside 7,400 warnings — both series use the full plot
  height. Each axis is titled with its level name in the series colour, so
  there is never a doubt which scale measures which bars.

## [1.6.1] - 2026-07-27

### Changed

- The chart's vertical axis now tops out at the tallest stack instead of a
  rounded-up "nice" ceiling that could waste up to half the plot as empty
  headroom; axis labels carry thousands separators.
- Chart colours are vivid now — saturated red for errors, bright amber for
  warnings — so the two levels are distinguishable at a glance instead of
  blurring into neighbouring earth tones.

## [1.6.0] - 2026-07-27

### Changed

- Cause and Suggestion on an issue card are stacked — label above text —
  instead of a two-column table. Reads better on narrow clients and wastes no
  width on a label column.

## [1.5.0] - 2026-07-27

### Changed

- New subject line format: date first, then the two counts, then the
  application — `27.07. — 49 ERRORS · 82 WARNINGS — WSU_eBusiness`. The
  urgency symbol and the new-issue count no longer appear in the subject.
- A period without a single error or warning no longer sends a mail. Opt into
  an "all clear" heartbeat via the new `send_empty_reports` config key.

## [1.4.0] - 2026-07-27

### Changed

- The report is now a pure function of the analysed time window: running the
  same period twice yields the identical report. "New" and the per-issue
  previous count compare against the immediately preceding window of the same
  length, read fresh from the logs — no longer against state left behind by
  earlier runs. The assessment store shrank to what it always should have
  been: a cache of AI assessments that saves requests without changing what
  the report says.

### Removed

- `AuditedIssue::$daysOpen` — run-history bookkeeping that was displayed
  nowhere.

## [1.3.0] - 2026-07-27

### Changed

- Default `ai.max_issues_per_run` raised from 15 to 100. With per-issue caps
  and the assessment cache in place, the issue counter rarely needs to be the
  limiting factor; the token budget remains the effective backstop.

### Added

- The report states how much of the input token budget the analysis used, so
  it is visible which cap — issue count or tokens — a run is approaching. Shown
  in the mail footer ("Input used: ~12,840 of 40,000 tokens."), the plain text
  variant, the CLI summary table and as a detail line in synchronous runs.

## [1.2.1] - 2026-07-27

### Changed

- The channel divider in the report email is now a filled, full-width bar —
  dark for log channels, indigo for the queue section — instead of a thin
  underline that was easy to scroll past.
- `demo.html` in the repository root is a committed, always-current preview of
  the report email, rewritten on every test run; `composer demo` regenerates it
  alone. A `.gitattributes` keeps the demo, docs and tests out of the composer
  dist.

## [1.2.0] - 2026-07-27

### Changed

- A synchronous run (`error-audit:send --sync` / `--dry-run`) now narrates its
  progress on the console instead of hiding behind a single spinner: one line
  per phase (collecting, previous period, analysis, chart, sending) with counts,
  and one line per issue stating what happened to it — analysed with its cost,
  served from cache, skipped by the budget, or failed. Queued runs are
  unaffected. Applications embedding the package can implement the new
  `AuditProgress` contract to receive the same signals.

## [1.1.0] - 2026-07-27

### Added

- Failed queue jobs are included in the report as issues. Their exceptions
  never reach a log file — they are read from the queue's failed-job store
  (`queue.failed`) instead, appear under the `failed-jobs` channel with the job
  class in the message, and flow through the same fingerprinting, redaction and
  assessment as log entries. Best effort by design: applications without a
  failed-job table, or with a driver other than `database` / `database-uuids`,
  contribute nothing. Opt out via `failed_jobs.enabled`.
- The issue list in the report email is now sectioned per channel: a divider
  names the channel (or the queue) before its cards, so the reader always knows
  where they are while scrolling. Dividers only appear when a report spans more
  than one channel. Failed-job issues additionally carry a QUEUE badge on the
  card itself. Both mail variants (HTML and plain text) are sectioned alike.

## [1.0.2] - 2026-07-27

### Fixed

- Report delivery to the configured recipient addresses crashed with
  "An email must have a To, Cc, or Bcc header": Laravel's MailChannel sends a
  Mailable returned from `toMail()` as-is and never applies the notifiable's
  mail route. The recipients are now copied onto the mailable itself. Delivery
  via `notifiableUsing()` was unaffected.

## [1.0.1] - 2026-07-27

### Changed

- Default `ai.max_input_tokens` corrected from 500000 to the intended 40000.
  The cumulative per-run input budget now matches the code fallback; with the
  default 20k per-issue cap, two maximally sized issues fill the window.

## [1.0.0] - 2026-07-26

### Added

- Log channel discovery from the application's own logging configuration,
  covering `single`, `daily`, nested `stack` and file based `monolog` channels.
- Streaming parser for the standard Monolog line format, including multi-line
  stack traces and exception classes carried in the serialised context.
- Fingerprint based grouping that normalises ids, uuids, paths, timestamps and
  addresses so one cause forms one group.
- Redaction layer with a fixed pattern list, a Shannon entropy detector for
  unanticipated credential formats, and fail-closed discarding of samples that
  end up mostly masked. It cannot be disabled.
- AI assessment of each distinct issue exactly once, cached by fingerprint
  across runs, with caps on issue count, per-run and per-prompt input tokens,
  and a bounded response. Ships with `gemini-3.5-flash-lite` as a working
  default; required output fields guarantee every assessment is complete.
- The application's own source files named in a stack trace are sent with the
  error by default, so the model reads the code at the failure site. Strictly
  whitelisted to the project's own directories, redacted, opt-out via
  `include_source_files`.
- Responsive report email built on Laravel's own mail components with a
  packaged theme, per-level summary tiles, issue cards, a stacked bar timeline
  chart rendered with GD (no browser required), and a plain text alternative.
- Delivery through Laravel's notification layer: route the report to any
  notifiable and any channels; runtime resolvers for every setting so values can
  come from a database rather than frozen config.
- `error-audit:send` and `error-audit:preview` commands, an opt-in browser
  preview route (including a `?prompts=1` view of the exact prompts), plus
  `GenerateErrorAuditJob` for queued generation.
