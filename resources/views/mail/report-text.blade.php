{!! $report->applicationName !!}
{{ $report->periodStart->format('d M Y, H:i') }} – {{ $report->periodEnd->format('d M Y, H:i') }}

{{ __('Errors') }}: {{ number_format($report->errorCount) }}
{{ __('Warnings') }}: {{ number_format($report->warningCount) }}
@if ($report->isEmpty())

{!! __('No errors or warnings were logged during this period.') !!}
@endif
@foreach ($detailedIssues as $issue)

--------------------------------------------------
{!! $issue->title !!}
{{ $issue->group->level->label() }} · {!! trans_choice('{1}once|[2,*]:count times', $issue->group->count(), ['count' => number_format($issue->group->count())]) !!} · {{ implode(', ', $issue->group->channels()) }}
@if ($issue->message)

{!! $issue->message !!}
@endif
@if ($issue->stackFrames)

@foreach ($issue->stackFrames as $frame)
{!! $frame !!}
@endforeach
@endif
@endforeach
@if ($remainingIssues)

--------------------------------------------------
{{ __('Further issues') }}

@foreach ($remainingIssues as $issue)
{{ number_format($issue->group->count()) }} × {!! $issue->title !!}
@endforeach
@endif
