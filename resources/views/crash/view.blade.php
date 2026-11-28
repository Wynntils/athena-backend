<?php
/**
 * @var \App\Models\CombinedCrashReport $combinedCrashReport
 * @var \Illuminate\Support\Collection<int, \App\Models\CrashReport> $crashReports
 * @var \App\Models\CrashReport $selectedCrashReport
 * @var int $sharedLineCount
 * @var \Illuminate\Support\Collection<int, array{action: \App\Models\CrashReportAction, blocked_reason: string|null}> $actions
 */
?>

@inject('crashReportCombiner', 'App\Services\CrashReportCombiner')

@extends('layouts.app')

@section('title', $selectedCrashReport->getTitle())

@push('header')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/simplemde/latest/simplemde.min.css">
    <script src="https://cdn.jsdelivr.net/simplemde/latest/simplemde.min.js"></script>
    <link rel="stylesheet" href="{{ asset('css/crash.css') }}">
@endpush

@php
    $isCombined = $crashReports->count() > 1;
    $overallVersionRange = $crashReportCombiner->versionRange($combinedCrashReport->allOccurrences()->pluck('version'));
    $formatVersionRange = static fn (array $range): string => $range['highest'] === null
        ? 'Unknown'
        : ($range['lowest'] === $range['highest'] ? 'v'.$range['highest'] : 'v'.$range['lowest'].' – v'.$range['highest']);
    $histogramDays = 30;
    $dailyCounts = $combinedCrashReport->getDailyOccurrenceCounts($histogramDays);
    $highestDailyCount = max(1, max($dailyCounts));
    $earliestOccurrence = $combinedCrashReport->getEarliestOccurrenceDate();
    $latestOccurrence = $combinedCrashReport->getLatestOccurrenceDate();
@endphp

@section('content')
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <a href="{{ route('crash.index') }}">Crash reports</a>
        <i class="bi bi-chevron-right" aria-hidden="true"></i>
        <span class="font-monospace">#{{ $combinedCrashReport->id }}</span>
    </nav>

    @include('crash.partials.flash', ['fromIndex' => false])

    <header class="issue-header">
        <div class="issue-heading">
            <span class="status-icon {{ $combinedCrashReport->handled ? 'is-handled' : 'is-unhandled' }}" id="statusIcon" aria-hidden="true">
                <i class="bi {{ $combinedCrashReport->handled ? 'bi-check-circle-fill' : 'bi-record-circle' }}"></i>
            </span>
            <div class="min-w-0">
                <h1>{{ $selectedCrashReport->getTitle() }}</h1>
                @if($subtitle = $selectedCrashReport->getSubtitle())
                    <div class="issue-sub">{{ $subtitle }}</div>
                @endif
                <div class="issue-meta">
                    <span class="chip {{ $combinedCrashReport->handled ? 'chip-handled' : 'chip-unhandled' }}" id="statusChip">{{ $combinedCrashReport->handled ? 'Handled' : 'Unhandled' }}</span>
                    @if($isCombined)
                        <span class="chip chip-combined">Combined ×{{ $crashReports->count() }}</span>
                    @endif
                    @if($combinedCrashReport->isNew())
                        <span class="chip chip-new">New</span>
                    @endif
                    <span class="chip chip-muted" id="mutedChip" @if(! $combinedCrashReport->isMuted()) hidden @endif><i class="bi bi-bell-slash" aria-hidden="true"></i>Muted</span>
                    <span>{{ trans_choice('{1} :count occurrence|[2,*] :count occurrences', $combinedCrashReport->getOccurrenceCount(), ['count' => number_format($combinedCrashReport->getOccurrenceCount())]) }}</span>
                    <span class="font-monospace">{{ $formatVersionRange($overallVersionRange) }}</span>
                    <span title="{{ $latestOccurrence }}">Last seen {{ $latestOccurrence?->diffForHumans() }}</span>
                </div>
            </div>
        </div>
        <div class="issue-actions">
            <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal">
                <i class="bi bi-trash3" aria-hidden="true"></i><span>Delete</span>
            </button>
            <button type="button" class="btn btn-secondary" id="mutedToggle" data-muted="{{ $combinedCrashReport->isMuted() ? 'true' : 'false' }}"
                    title="Muted crash reports are hidden from the unhandled list and never alert Discord">
                <i class="bi {{ $combinedCrashReport->isMuted() ? 'bi-bell' : 'bi-bell-slash' }}" aria-hidden="true"></i>
                <span>{{ $combinedCrashReport->isMuted() ? 'Unmute' : 'Mute' }}</span>
            </button>
            <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#mergeModal">
                <i class="bi bi-intersect" aria-hidden="true"></i><span>Merge</span>
            </button>
            <button type="button" class="btn btn-secondary" id="copyTrace">
                <i class="bi bi-discord" aria-hidden="true"></i><span>Copy for Discord</span>
            </button>
            <button type="button" class="btn {{ $combinedCrashReport->handled ? 'btn-secondary' : 'btn-primary' }}" id="handledToggle"
                    data-handled="{{ $combinedCrashReport->handled ? 'true' : 'false' }}">
                <i class="bi {{ $combinedCrashReport->handled ? 'bi-arrow-counterclockwise' : 'bi-check2' }}" aria-hidden="true"></i>
                <span>{{ $combinedCrashReport->handled ? 'Mark unhandled' : 'Mark handled' }}</span>
            </button>
        </div>
    </header>

    <div class="issue-layout">
        <div class="min-w-0">
            <section class="section" aria-labelledby="traceHeading">
                <div class="section-head">
                    <h2 class="section-title" id="traceHeading">Stack trace</h2>
                    <div class="section-tools">
                        <button type="button" class="btn btn-ghost btn-sm" id="toggleTrace">
                            <i class="bi bi-arrows-expand" aria-hidden="true"></i><span>Expand</span>
                        </button>
                    </div>
                </div>
                <div class="trace-card">
                    <div class="trace-card-head">
                        <span>Coalesced report <span class="mono" id="selectedTraceHash">{{ $selectedCrashReport->trace_hash }}</span></span>
                        <span class="col-hide-sm" aria-hidden="true">·</span>
                        <span id="selectedTraceCount">{{ trans_choice('{1} :count occurrence|[2,*] :count occurrences', count($selectedCrashReport->occurrences)) }}</span>
                        @if($sharedLineCount > 0)
                            <span class="trace-legend">
                                <span class="trace-legend-swatch" aria-hidden="true"></span>
                                First {{ $sharedLineCount }} lines shared by all {{ $crashReports->count() }} reports
                            </span>
                        @endif
                    </div>
                    @foreach($crashReports as $crashReport)
                        <pre @class(['crash-trace', 'd-none' => $crashReport->isNot($selectedCrashReport)])
                             data-trace="{{ $crashReport->trace_hash }}"
                             data-count="{{ count($crashReport->occurrences) }}"
                             data-count-label="{{ trans_choice('{1} :count occurrence|[2,*] :count occurrences', count($crashReport->occurrences)) }}"
                             tabindex="0"><code>@foreach($crashReportCombiner->splitLines($crashReport->trace) as $index => $line)<span @class(['trace-line', 'is-shared' => $index < $sharedLineCount, 'is-divergence' => $isCombined && $index === $sharedLineCount])>{{ $line === '' ? ' ' : $line }}</span>@endforeach</code></pre>
                    @endforeach
                </div>
            </section>

            <section class="section" aria-labelledby="groupsHeading">
                <div class="section-head">
                    <h2 class="section-title" id="groupsHeading">
                        {{ $isCombined ? 'Coalesced reports' : 'Occurrences' }}
                        <span class="count">{{ $isCombined ? $crashReports->count() : $combinedCrashReport->getOccurrenceCount() }}</span>
                    </h2>
                    @if($isCombined)
                        <div class="section-tools">
                            <button type="button" class="btn btn-ghost btn-sm" data-bs-toggle="modal" data-bs-target="#splitModal">
                                <i class="bi bi-scissors" aria-hidden="true"></i><span>Split</span>
                            </button>
                        </div>
                    @endif
                </div>
                <div class="table-card">
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th class="toggle-column"><span class="visually-hidden">Expand</span></th>
                                <th>Report</th>
                                <th class="col-hide-sm">{{ $isCombined ? 'Differs at' : 'First line' }}</th>
                                <th class="num">Occurrences</th>
                                <th>Versions</th>
                                <th class="col-hide-sm">Last seen</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($crashReports as $crashReport)
                                @php
                                    $traceLines = $crashReportCombiner->splitLines($crashReport->trace);
                                    $groupLatest = $crashReport->getLatestOccurrenceDate();
                                @endphp
                                <tr @class(['group-row', 'is-selected' => $crashReport->is($selectedCrashReport)])
                                    data-select-trace="{{ $crashReport->trace_hash }}">
                                    <td class="toggle-column">
                                        <button type="button" class="expand-button" data-toggle-occurrences="{{ $crashReport->trace_hash }}"
                                                aria-expanded="false" aria-label="Show individual occurrences for {{ str($crashReport->trace_hash)->limit(7, '') }}">
                                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                    <td class="mono group-hash">{{ str($crashReport->trace_hash)->limit(7, '') }}</td>
                                    <td class="mono group-differs col-hide-sm" title="{{ trim($traceLines[$sharedLineCount] ?? $traceLines[0]) }}">{{ trim($traceLines[$sharedLineCount] ?? $traceLines[0]) }}</td>
                                    <td class="num">{{ count($crashReport->occurrences) }}</td>
                                    <td class="mono text-nowrap">{{ $formatVersionRange($crashReportCombiner->versionRange(collect($crashReport->occurrences)->pluck('version'))) }}</td>
                                    <td class="text-nowrap col-hide-sm" title="{{ $groupLatest }}">{{ $groupLatest->diffForHumans() }}</td>
                                </tr>
                                <tr class="d-none occurrence-details" data-occurrences="{{ $crashReport->trace_hash }}">
                                    <td colspan="6">
                                        <table class="data-table">
                                            <thead>
                                            <tr>
                                                <th>Version</th>
                                                <th>Reported at</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @foreach(collect($crashReport->occurrences)->reverse() as $occurrence)
                                                @php($occurrence = (array) $occurrence)
                                                <tr>
                                                    <td class="mono">{{ $occurrence['version'] ?? 'Unknown' }}</td>
                                                    <td>{{ \Carbon\Carbon::parse($occurrence['time']) }}</td>
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section class="section" aria-labelledby="commentsHeading">
                <div class="section-head">
                    <h2 class="section-title" id="commentsHeading">Comments</h2>
                </div>
                <div class="timeline" id="comments">
                    @forelse($combinedCrashReport->comments ?? [] as $comment)
                        @php($comment = (object) $comment)
                        <article class="comment" data-comment="{{ $comment->id }}">
                            <span class="app-avatar" aria-hidden="true">{{ str($comment->user)->substr(0, 1) }}</span>
                            <div class="comment-body">
                                <div class="comment-head">
                                    <strong>{{ $comment->user }}</strong>
                                    <time datetime="{{ \Carbon\Carbon::parse($comment->time)->toIso8601String() }}">{{ \Carbon\Carbon::parse($comment->time)->diffForHumans() }}</time>
                                    @if($comment->user_id === auth()->id())
                                        <button type="button" class="btn btn-danger btn-sm" data-remove>Delete</button>
                                    @endif
                                </div>
                                <div class="comment-text">{!! $comment->comment !!}</div>
                            </div>
                        </article>
                    @empty
                        <p class="timeline-empty mb-0" id="noComments">No comments yet. Leave notes on the cause or a linked fix here.</p>
                    @endforelse
                </div>
                <form class="comment-form" id="comment-form">
                    <label for="comment-text" class="form-label">Add a comment</label>
                    <textarea class="form-control" id="comment-text" rows="3"></textarea>
                    <div class="comment-form-actions">
                        <button type="submit" class="btn btn-primary">Comment</button>
                    </div>
                </form>
            </section>
        </div>

        <aside class="issue-sidebar" aria-label="Crash details">
            <div class="side-block">
                <div class="side-label">Last {{ $histogramDays }} days</div>
                <svg class="side-histogram" viewBox="0 0 300 48" preserveAspectRatio="none" role="img"
                     aria-label="{{ trans_choice('{0} No occurrences|{1} :count occurrence|[2,*] :count occurrences', array_sum($dailyCounts)) }} in the last {{ $histogramDays }} days">
                    @foreach($dailyCounts as $index => $count)
                        @php($barHeight = $count > 0 ? max(4, round($count / $highestDailyCount * 46)) : 2)
                        <rect @class(['has-count' => $count > 0]) x="{{ $index * 10 }}" y="{{ 48 - $barHeight }}" width="7.5" height="{{ $barHeight }}" rx="1"></rect>
                    @endforeach
                </svg>
                <div class="side-histogram-axis">
                    <span>{{ now()->subDays($histogramDays - 1)->format('j M') }}</span>
                    <span>{{ trans_choice('{0} No occurrences|{1} :count occurrence|[2,*] :count occurrences', array_sum($dailyCounts)) }}</span>
                    <span>Today</span>
                </div>
            </div>
            <div class="side-block">
                <div class="side-label">Status</div>
                <dl class="facts">
                    <dt>State</dt>
                    <dd id="sideStatus">{{ $combinedCrashReport->handled ? 'Handled' : 'Unhandled' }}</dd>
                    <dt>Handled up to</dt>
                    <dd class="mono" id="handledVersion">{{ $combinedCrashReport->handled && $combinedCrashReport->handled_version ? 'v'.$combinedCrashReport->handled_version : '—' }}</dd>
                    <dt>Alerts</dt>
                    <dd id="sideMuted">{{ $combinedCrashReport->isMuted() ? 'Muted'.($combinedCrashReport->muted_by ? ' by '.$combinedCrashReport->muted_by : '') : 'On' }}</dd>
                </dl>
            </div>
            @if($actions->isNotEmpty())
                <div class="side-block">
                    <div class="side-label">History</div>
                    <ol class="history">
                        @foreach($actions as $entry)
                            @php($action = $entry['action'])
                            <li @class(['history-item', 'is-undone' => $action->isUndone()])>
                                <span class="history-text">{{ ucfirst($action->describe()) }}</span>
                                <span class="history-meta">
                                    {{ $action->username ?? 'Someone' }} · <time datetime="{{ $action->created_at->toIso8601String() }}" title="{{ $action->created_at }}">{{ $action->created_at->diffForHumans() }}</time>
                                    @if($action->isUndone())
                                        · undone{{ $action->undone_by ? ' by '.$action->undone_by : '' }}
                                    @endif
                                </span>
                                @if(! $action->isUndone())
                                    @if($entry['blocked_reason'] === null)
                                        <form method="post" action="{{ route('crash.action.undo', ['crashReportAction' => $action]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm">
                                                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Undo</span>
                                            </button>
                                        </form>
                                    @else
                                        <span class="history-blocked">{{ $entry['blocked_reason'] }}</span>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </div>
            @endif
            <div class="side-block">
                <div class="side-label">Details</div>
                <dl class="facts">
                    <dt>Occurrences</dt>
                    <dd>{{ number_format($combinedCrashReport->getOccurrenceCount()) }}</dd>
                    <dt>Coalesced reports</dt>
                    <dd>{{ $crashReports->count() }}</dd>
                    <dt>Versions</dt>
                    <dd class="mono">{{ $formatVersionRange($overallVersionRange) }}</dd>
                    <dt>First seen</dt>
                    <dd title="{{ $earliestOccurrence }}">{{ $earliestOccurrence?->format('j M Y') }}</dd>
                    <dt>Last seen</dt>
                    <dd title="{{ $latestOccurrence }}">{{ $latestOccurrence?->format('j M Y, H:i') }}</dd>
                    <dt>Combination</dt>
                    <dd class="mono">#{{ $combinedCrashReport->id }}</dd>
                </dl>
            </div>
        </aside>
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" action="{{ route('crash.combined.delete', ['combinedCrashReport' => $combinedCrashReport]) }}">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <span class="modal-icon" aria-hidden="true"><i class="bi bi-trash3"></i></span>
                    <h2 class="modal-title" id="deleteModalTitle">Delete crash report #{{ $combinedCrashReport->id }}?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="delete-target">{{ $selectedCrashReport->getTitle() }}</p>
                    <p>
                        This permanently removes
                        <strong>{{ trans_choice('{1} :count coalesced report|[2,*] :count coalesced reports', $crashReports->count()) }}</strong>
                        and <strong>{{ trans_choice('{1} :count occurrence|[2,*] :count occurrences', $combinedCrashReport->getOccurrenceCount()) }}</strong>,
                        including comments. This cannot be undone.
                    </p>
                    <p class="mb-0 text-muted-soft">If the same crash is reported again, it will show up as a new crash report.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" autofocus>Cancel</button>
                    <button type="submit" class="btn btn-danger-solid">
                        <i class="bi bi-trash3" aria-hidden="true"></i>Delete crash report
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="mergeModal" tabindex="-1" aria-labelledby="mergeModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" action="{{ route('crash.combined.merge', ['combinedCrashReport' => $combinedCrashReport]) }}">
                @csrf
                <div class="modal-header">
                    <span class="modal-icon modal-icon-accent" aria-hidden="true"><i class="bi bi-intersect"></i></span>
                    <h2 class="modal-title" id="mergeModalTitle">Merge crash report #{{ $combinedCrashReport->id }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>
                        Moves all <strong>{{ trans_choice('{1} :count coalesced report|[2,*] :count coalesced reports', $crashReports->count()) }}</strong>
                        and comments into another crash report, then removes #{{ $combinedCrashReport->id }}. New reports of this crash will land in the other one.
                    </p>
                    <label for="mergeTarget" class="form-label">Merge into crash report</label>
                    <input type="text" class="form-control font-monospace @error('target') is-invalid @enderror" id="mergeTarget" name="target"
                           value="{{ old('target') }}" placeholder="#123 or a crash report link" autocomplete="off" required>
                    @error('target')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <p class="mb-0 mt-2 text-muted-soft">The merged report stays handled only if both were handled.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-intersect" aria-hidden="true"></i>Merge
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if($isCombined)
        <div class="modal fade" id="splitModal" tabindex="-1" aria-labelledby="splitModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <form class="modal-content" method="post" action="{{ route('crash.combined.split', ['combinedCrashReport' => $combinedCrashReport]) }}">
                    @csrf
                    <div class="modal-header">
                        <span class="modal-icon modal-icon-accent" aria-hidden="true"><i class="bi bi-scissors"></i></span>
                        <h2 class="modal-title" id="splitModalTitle">Split crash report #{{ $combinedCrashReport->id }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Select the coalesced reports that are a different crash. They move into a new crash report with the same handled state; comments stay here.</p>
                        <fieldset class="split-options">
                            <legend class="visually-hidden">Coalesced reports to split off</legend>
                            @include('crash.partials.split-options', ['crashReports' => $crashReports, 'sharedLineCount' => $sharedLineCount, 'selectedTraceHashes' => old('reports', [])])
                        </fieldset>
                        @if($errors->has('reports') || $errors->has('reports.*'))
                            <div class="alert alert-danger mt-3 mb-0" role="alert">{{ $errors->first('reports') ?: $errors->first('reports.*') }}</div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="splitSubmit" disabled>
                            <i class="bi bi-scissors" aria-hidden="true"></i><span>Split off</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endpush

@push('scripts')
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content')

        const deleteModal = document.querySelector('#deleteModal')
        deleteModal.addEventListener('shown.bs.modal', function () {
            deleteModal.querySelector('[data-bs-dismiss="modal"].btn').focus()
        })
        deleteModal.querySelector('form').addEventListener('submit', function () {
            const submitButton = this.querySelector('[type="submit"]')
            submitButton.disabled = true
            submitButton.lastChild.textContent = 'Deleting…'
        })

        const mergeModal = document.querySelector('#mergeModal')
        mergeModal.addEventListener('shown.bs.modal', function () {
            mergeModal.querySelector('#mergeTarget').focus()
        })
        mergeModal.querySelector('form').addEventListener('submit', function () {
            const submitButton = this.querySelector('[type="submit"]')
            submitButton.disabled = true
            submitButton.lastChild.textContent = 'Merging…'
        })

        const splitModal = document.querySelector('#splitModal')
        if (splitModal) {
            const splitCheckboxes = splitModal.querySelectorAll('input[name="reports[]"]')
            const splitSubmit = splitModal.querySelector('#splitSubmit')

            function updateSplitSubmit () {
                const selectedCount = Array.from(splitCheckboxes).filter(checkbox => checkbox.checked).length

                splitSubmit.disabled = selectedCount === 0 || selectedCount === splitCheckboxes.length
                splitSubmit.querySelector('span').innerText = selectedCount === splitCheckboxes.length
                    ? 'Leave at least one'
                    : (selectedCount > 1 ? 'Split off ' + selectedCount + ' reports' : 'Split off')
            }

            splitCheckboxes.forEach(checkbox => checkbox.addEventListener('change', updateSplitSubmit))
            updateSplitSubmit()

            splitModal.querySelector('form').addEventListener('submit', function () {
                splitSubmit.disabled = true
                splitSubmit.querySelector('span').innerText = 'Splitting…'
            })
        }

        @if($errors->has('target'))
            document.querySelector('[data-bs-target="#mergeModal"]').click()
        @elseif($errors->has('reports') || $errors->has('reports.*'))
            document.querySelector('[data-bs-target="#splitModal"]').click()
        @endif

        const toggleTraceButton = document.querySelector('#toggleTrace')
        const copyTraceButton = document.querySelector('#copyTrace')
        const selectedTraceHash = document.querySelector('#selectedTraceHash')
        const selectedTraceCount = document.querySelector('#selectedTraceCount')
        let isTraceExpanded = false

        function visibleTrace () {
            return document.querySelector('[data-trace]:not(.d-none)')
        }

        function setButtonContent (button, icon, label) {
            button.querySelector('.bi').className = 'bi ' + icon
            button.querySelector('span').innerText = label
        }

        toggleTraceButton.addEventListener('click', function () {
            isTraceExpanded = ! isTraceExpanded
            document.querySelectorAll('[data-trace]').forEach(trace => trace.classList.toggle('is-expanded', isTraceExpanded))
            setButtonContent(toggleTraceButton, isTraceExpanded ? 'bi-arrows-collapse' : 'bi-arrows-expand', isTraceExpanded ? 'Collapse' : 'Expand')
        })

        copyTraceButton.addEventListener('click', function () {
            const markdownTrace = '```java\n' + visibleTrace().innerText.trim() + '\n```'

            navigator.clipboard.writeText(markdownTrace).then(() => {
                setButtonContent(copyTraceButton, 'bi-check2', 'Copied')
                setTimeout(() => setButtonContent(copyTraceButton, 'bi-discord', 'Copy for Discord'), 1500)
            })
        })

        document.querySelectorAll('[data-select-trace]').forEach(row => {
            row.addEventListener('click', function () {
                const traceHash = row.dataset.selectTrace

                document.querySelectorAll('[data-trace]').forEach(trace => {
                    trace.classList.toggle('d-none', trace.dataset.trace !== traceHash)
                })
                document.querySelectorAll('[data-select-trace]').forEach(otherRow => {
                    otherRow.classList.toggle('is-selected', otherRow === row)
                })
                selectedTraceHash.innerText = traceHash
                selectedTraceCount.innerText = visibleTrace().dataset.countLabel

                const url = new URL(window.location.href)
                url.searchParams.set('report', traceHash)
                window.history.replaceState(null, '', url)
            })
        })

        document.querySelectorAll('[data-toggle-occurrences]').forEach(button => {
            button.addEventListener('click', function (event) {
                event.stopPropagation()

                const details = document.querySelector('[data-occurrences="' + button.dataset.toggleOccurrences + '"]')
                const isExpanded = details.classList.toggle('d-none') === false

                button.setAttribute('aria-expanded', isExpanded.toString())
                button.classList.toggle('is-expanded', isExpanded)
            })
        })

        const mutedToggle = document.querySelector('#mutedToggle')
        mutedToggle.addEventListener('click', function () {
            const willBeMuted = mutedToggle.dataset.muted !== 'true'
            mutedToggle.disabled = true

            fetch("{{ route('crash.muted', ['combinedCrashReport' => $combinedCrashReport]) }}", {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ muted: willBeMuted.toString() })
            })
                .then(response => response.json())
                .then(data => {
                    if (! data.success) {
                        return
                    }

                    mutedToggle.dataset.muted = willBeMuted.toString()
                    setButtonContent(mutedToggle, willBeMuted ? 'bi-bell' : 'bi-bell-slash', willBeMuted ? 'Unmute' : 'Mute')
                    document.querySelector('#mutedChip').hidden = ! willBeMuted
                    document.querySelector('#sideMuted').innerText = willBeMuted ? 'Muted by ' + data.muted_by : 'On'
                })
                .catch(error => console.log(error))
                .finally(() => {
                    mutedToggle.disabled = false
                })
        })

        const handledToggle = document.querySelector('#handledToggle')
        handledToggle.addEventListener('click', function () {
            const willBeHandled = handledToggle.dataset.handled !== 'true'
            handledToggle.disabled = true

            fetch("{{ route('crash.handled', ['combinedCrashReport' => $combinedCrashReport]) }}", {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ handled: willBeHandled.toString() })
            })
                .then(response => response.json())
                .then(data => {
                    if (! data.success) {
                        return
                    }

                    const statusChip = document.querySelector('#statusChip')
                    const statusIcon = document.querySelector('#statusIcon')

                    handledToggle.dataset.handled = willBeHandled.toString()
                    handledToggle.classList.toggle('btn-primary', ! willBeHandled)
                    handledToggle.classList.toggle('btn-secondary', willBeHandled)
                    setButtonContent(handledToggle, willBeHandled ? 'bi-arrow-counterclockwise' : 'bi-check2', willBeHandled ? 'Mark unhandled' : 'Mark handled')

                    statusChip.innerText = willBeHandled ? 'Handled' : 'Unhandled'
                    statusChip.classList.toggle('chip-handled', willBeHandled)
                    statusChip.classList.toggle('chip-unhandled', ! willBeHandled)
                    statusIcon.classList.toggle('is-handled', willBeHandled)
                    statusIcon.classList.toggle('is-unhandled', ! willBeHandled)
                    statusIcon.querySelector('.bi').className = 'bi ' + (willBeHandled ? 'bi-check-circle-fill' : 'bi-record-circle')

                    document.querySelector('#sideStatus').innerText = willBeHandled ? 'Handled' : 'Unhandled'
                    document.querySelector('#handledVersion').innerText = willBeHandled && data.handled_version ? 'v' + data.handled_version : '—'
                })
                .catch(error => console.log(error))
                .finally(() => {
                    handledToggle.disabled = false
                })
        })

        var simplemde = new SimpleMDE({
            element: document.getElementById('comment-text'),
            spellChecker: false,
            status: false,
            placeholder: 'Leave a comment. Markdown is supported.'
        })

        const commentForm = document.querySelector('#comment-form')
        commentForm.addEventListener('submit', function (e) {
            e.preventDefault()
            simplemde.togglePreview()
            const comment = document.querySelector('#comment-form .editor-preview').innerHTML

            if (comment === '') {
                setTimeout(() => {
                    simplemde.togglePreview()
                }, 100)
                return
            }

            fetch("{{ route('crash.comment', ['combinedCrashReport' => $combinedCrashReport]) }}", {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({ comment: comment })
            })
                .then(response => response.json())
                .then(data => {
                    if (! data.success) {
                        return
                    }

                    simplemde.togglePreview()
                    simplemde.value('')
                    document.querySelector('#noComments')?.remove()
                    document.querySelector('#comments').insertAdjacentHTML('beforeend', `
                        <article class="comment" data-comment="${data.comment.id}">
                            <span class="app-avatar" aria-hidden="true">${data.comment.user.charAt(0)}</span>
                            <div class="comment-body">
                                <div class="comment-head">
                                    <strong>${data.comment.user}</strong>
                                    <time>just now</time>
                                    <button type="button" class="btn btn-danger btn-sm" data-remove>Delete</button>
                                </div>
                                <div class="comment-text">${data.comment.comment}</div>
                            </div>
                        </article>
                    `)
                    document.querySelectorAll('[data-remove]').forEach(addRemoveEvent)
                })
                .catch(error => console.log(error))
        })

        document.querySelectorAll('[data-remove]').forEach(addRemoveEvent)

        function addRemoveEvent (button) {
            if (button.dataset.bound) {
                return
            }
            button.dataset.bound = 'true'

            button.addEventListener('click', function () {
                const comment = button.closest('[data-comment]')

                fetch("{{ route('crash.comment.delete', ['combinedCrashReport' => $combinedCrashReport]) }}", {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ commentId: comment.getAttribute('data-comment') })
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            comment.remove()
                        }
                    })
                    .catch(error => console.log(error))
            })
        }
    </script>
@endpush
