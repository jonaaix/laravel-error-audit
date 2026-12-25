@php
   use Aaix\LaravelErrorAudit\Sources\FailedJobsSource;

   $level = $issue->group->level;
   $isQueue = in_array(FailedJobsSource::CHANNEL, $issue->group->channels(), true);
   $lastSeenTime = $report->formatTimestamp($issue->group->lastSeen());
@endphp
<table class="audit-card" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="border-left: 4px solid {{ $level->textColor() }};">
<tr>
<td class="audit-card-head">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="audit-card-badges" valign="top">
<span class="audit-badge" style="background-color: {{ $level->tintColor() }}; color: {{ $level->textColor() }};">{{ $level->label() }}</span>@if ($isQueue) <span class="audit-badge audit-badge-queue">&#8635;&nbsp;{{ __('QUEUE') }}</span>@endif
</td>
<td class="audit-card-figure" valign="middle" align="right" width="90">
<span class="audit-card-count"><span class="audit-card-count-mark">&times;</span>{{ number_format($issue->group->count(), 0, ',', '.') }}</span>
</td>
</tr>
</table>

<p class="audit-card-title">{{ $issue->title }}</p>
@if ($issue->stackFrames)
<p class="audit-card-origin">{!! implode('<br>', array_map('e', $issue->stackFrames)) !!}</p>
@endif
</td>
</tr>

@if ($issue->message)
<tr>
<td class="audit-card-detail">
<p class="audit-card-value audit-card-value-last">{{ $issue->message }}</p>
</td>
</tr>
@endif

<tr>
<td class="audit-card-foot">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="audit-card-foot-meta">{{ __('last seen') }} <span class="audit-foot-time">{{ $lastSeenTime }}</span></td>
<td class="audit-card-foot-channel" align="right">{{ __('CHANNEL') }} <span class="audit-card-channel">{{ implode(', ', $issue->group->channels()) }}</span></td>
</tr>
</table>
</td>
</tr>
</table>
