<?php
/**
 * @var \Illuminate\Support\Collection<int, \App\Models\CrashReport> $crashReports
 * @var int $sharedLineCount
 * @var list<string> $selectedTraceHashes
 */
?>

@inject('crashReportCombiner', 'App\Services\CrashReportCombiner')

@foreach($crashReports as $crashReport)
    @php($traceLines = $crashReportCombiner->splitLines($crashReport->trace))
    <label class="split-option">
        <input type="checkbox" class="form-check-input" name="reports[]" value="{{ $crashReport->trace_hash }}"
               @checked(in_array($crashReport->trace_hash, $selectedTraceHashes, true))>
        <span class="mono split-option-hash">{{ str($crashReport->trace_hash)->limit(7, '') }}</span>
        <span class="mono split-option-line" title="{{ trim($traceLines[$sharedLineCount] ?? $traceLines[0]) }}">{{ trim($traceLines[$sharedLineCount] ?? $traceLines[0]) }}</span>
        <span class="split-option-count">{{ trans_choice('{1} :count occurrence|[2,*] :count occurrences', count($crashReport->occurrences)) }}</span>
    </label>
@endforeach
