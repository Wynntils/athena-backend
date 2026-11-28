{{-- If in dev environment --}}
@if(app()->environment('local'))
    @php
        if(request()->get('purge', false)) {
            \App\Models\CrashReport::query()->delete();
            \App\Models\CombinedCrashReport::query()->delete();
        }
        // Make sure at least 20 crash reports are available and able to be paginated
        if (\App\Models\CrashReport::count() < 20) {
            \App\Models\CrashReport::factory()->count(20)->create()
                ->each(fn ($crashReport) => app(\App\Services\CrashReportCombiner::class)->attach($crashReport, null));
        }
    @endphp
@endif

<?php
/**
 * @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\CombinedCrashReport> $combinedCrashReports
 * @var bool $showHandled
 * @var bool $showMuted
 * @var list<string> $versions
 * @var string $selectedVersion
 */
?>

@inject('crashReportCombiner', 'App\Services\CrashReportCombiner')

@extends('layouts.app')

@section('title', 'Crash reports')

@push('header')
    <link rel="stylesheet" href="{{ asset('css/crash.css') }}">
@endpush

@php
    $search = request('search');
    $filterQuery = array_filter(['search' => $search, 'version' => $selectedVersion]);
    $histogramDays = 14;
    $failedCombinationId = (int) old('combined');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Crash reports</h1>
            <p class="page-sub">
                {{ number_format($combinedCrashReports->total()) }}
                {{ $showMuted ? 'muted combinations' : ($showHandled ? 'combinations' : 'unhandled combinations') }}{{ $selectedVersion ? ' seen in v'.$selectedVersion : '' }}{{ $search ? ' matching “'.$search.'”' : '' }}
            </p>
        </div>

        <form class="toolbar" method="get" id="crashFilters">
            @if($showMuted)
                <input type="hidden" name="muted" value="only">
            @elseif($showHandled)
                <input type="hidden" name="showHandled" value="on">
            @endif
            <nav class="segmented" aria-label="Status filter">
                <a href="{{ route('crash.index', $filterQuery) }}" @if(! $showHandled && ! $showMuted) aria-current="page" @endif>Unhandled</a>
                <a href="{{ route('crash.index', ['showHandled' => 'on'] + $filterQuery) }}" @if($showHandled && ! $showMuted) aria-current="page" @endif>All</a>
                <a href="{{ route('crash.index', ['muted' => 'only'] + $filterQuery) }}" @if($showMuted) aria-current="page" @endif>Muted</a>
            </nav>
            <label class="version-field mb-0">
                <span class="visually-hidden">Version</span>
                <i class="bi bi-tag" aria-hidden="true"></i>
                <select class="form-select" name="version" id="versionFilter">
                    <option value="">All versions</option>
                    @foreach($versions as $version)
                        <option value="{{ $version }}" @selected($version === $selectedVersion)>v{{ $version }}</option>
                    @endforeach
                </select>
            </label>
            <label class="search-field mb-0">
                <span class="visually-hidden">Search traces or hashes</span>
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="form-control" placeholder="Search traces or hashes" name="search" id="search"
                       value="{{ $search }}" autocomplete="off">
                <kbd>/</kbd>
            </label>
        </form>
    </div>

    @include('crash.partials.flash', ['fromIndex' => true])

    <div class="issue-list">
        @if($combinedCrashReports->isEmpty())
            <div class="empty-state">
                @if($search)
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <h2>No crash reports match “{{ $search }}”</h2>
                    <p class="mb-3">Search looks through full traces and coalesced report hashes.</p>
                    <a class="btn btn-secondary" href="{{ route('crash.index', array_filter(['showHandled' => $showHandled ? 'on' : null, 'version' => $selectedVersion])) }}">Clear search</a>
                @elseif($selectedVersion)
                    <i class="bi bi-tag" aria-hidden="true"></i>
                    <h2>No {{ $showHandled ? '' : 'unhandled ' }}crash reports from v{{ $selectedVersion }}</h2>
                    <p class="mb-3">Pick another version, or show every version.</p>
                    <a class="btn btn-secondary" href="{{ route('crash.index', array_filter(['showHandled' => $showHandled ? 'on' : null])) }}">All versions</a>
                @elseif($showMuted)
                    <i class="bi bi-bell-slash" aria-hidden="true"></i>
                    <h2>No muted crash reports</h2>
                    <p class="mb-0">Mute a crash report from its right-click menu to hide it here and stop its Discord alerts.</p>
                @else
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    <h2>{{ $showHandled ? 'No crash reports yet' : 'Every crash report is handled' }}</h2>
                    <p class="mb-0">New crashes land here as soon as the mod reports them.</p>
                @endif
            </div>
        @else
            <div class="issue-grid issue-list-head" aria-hidden="true">
                <span></span>
                <span>Crash</span>
                <span class="col-histogram">Last {{ $histogramDays }} days</span>
                <span class="num">Occurrences</span>
                <span class="num col-time">Last seen</span>
            </div>

            <div id="issueList">
                @foreach ($combinedCrashReports as $combinedCrashReport)
                    @php
                        $representativeCrashReport = $combinedCrashReport->getRepresentativeCrashReport();
                        $dailyCounts = $combinedCrashReport->getDailyOccurrenceCounts($histogramDays);
                        $highestDailyCount = max(1, max($dailyCounts));
                        $versionRange = $crashReportCombiner->versionRange($combinedCrashReport->allOccurrences()->pluck('version'));
                        $latestOccurrence = $combinedCrashReport->getLatestOccurrenceDate();
                    @endphp
                    <a class="issue issue-grid" href="{{ route('crash.combined.view', ['combinedCrashReport' => $combinedCrashReport]) }}"
                       data-combination="{{ $combinedCrashReport->id }}"
                       data-title="{{ $representativeCrashReport?->getTitle() }}"
                       data-handled="{{ $combinedCrashReport->handled ? 'true' : 'false' }}"
                       data-muted="{{ $combinedCrashReport->isMuted() ? 'true' : 'false' }}"
                       data-muted-url="{{ route('crash.muted', ['combinedCrashReport' => $combinedCrashReport]) }}"
                       data-report-count="{{ $combinedCrashReport->crash_reports_count }}"
                       data-report-label="{{ trans_choice('{1} :count coalesced report|[2,*] :count coalesced reports', $combinedCrashReport->crash_reports_count) }}"
                       data-occurrence-label="{{ trans_choice('{1} :count occurrence|[2,*] :count occurrences', $combinedCrashReport->getOccurrenceCount(), ['count' => number_format($combinedCrashReport->getOccurrenceCount())]) }}"
                       data-handled-url="{{ route('crash.handled', ['combinedCrashReport' => $combinedCrashReport]) }}"
                       data-merge-url="{{ route('crash.combined.merge', ['combinedCrashReport' => $combinedCrashReport]) }}"
                       data-split-url="{{ route('crash.combined.split', ['combinedCrashReport' => $combinedCrashReport]) }}"
                       data-delete-url="{{ route('crash.combined.delete', ['combinedCrashReport' => $combinedCrashReport]) }}">
                        @if($combinedCrashReport->handled)
                            <span class="status-icon is-handled" title="Handled"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span class="visually-hidden">Handled</span></span>
                        @else
                            <span class="status-icon is-unhandled" title="Unhandled"><i class="bi bi-record-circle" aria-hidden="true"></i><span class="visually-hidden">Unhandled</span></span>
                        @endif

                        <span class="issue-main">
                            <span class="issue-title">
                                <span class="issue-title-text">{{ $representativeCrashReport?->getTitle() }}</span>
                                @if($combinedCrashReport->crash_reports_count > 1)
                                    <span class="chip chip-combined" title="{{ $combinedCrashReport->crash_reports_count }} coalesced reports">Combined ×{{ $combinedCrashReport->crash_reports_count }}</span>
                                @endif
                                @if($combinedCrashReport->isNew())
                                    <span class="chip chip-new">New</span>
                                @endif
                                <span class="chip chip-muted" data-muted-chip @if(! $combinedCrashReport->isMuted()) hidden @endif><i class="bi bi-bell-slash" aria-hidden="true"></i>Muted</span>
                            </span>
                            @if($subtitle = $representativeCrashReport?->getSubtitle())
                                <span class="issue-sub d-block">{{ $subtitle }}</span>
                            @endif
                            <span class="issue-meta">
                                <span class="mono">#{{ $combinedCrashReport->id }}</span>
                                @if($versionRange['highest'])
                                    <span class="mono">{{ $versionRange['lowest'] === $versionRange['highest'] ? 'v'.$versionRange['highest'] : 'v'.$versionRange['lowest'].' – v'.$versionRange['highest'] }}</span>
                                @endif
                                <span class="col-hide-sm">First seen {{ $combinedCrashReport->getEarliestOccurrenceDate()?->diffForHumans() }}</span>
                                @if($combinedCrashReport->handled && $combinedCrashReport->handled_version)
                                    <span>Handled up to v{{ $combinedCrashReport->handled_version }}</span>
                                @endif
                            </span>
                        </span>

                        <span class="col-histogram">
                            <svg class="histogram" viewBox="0 0 132 28" preserveAspectRatio="none" role="img"
                                 aria-label="{{ trans_choice('{0} No occurrences|{1} :count occurrence|[2,*] :count occurrences', array_sum($dailyCounts)) }} in the last {{ $histogramDays }} days">
                                @foreach($dailyCounts as $index => $count)
                                    @php($barHeight = $count > 0 ? max(3, round($count / $highestDailyCount * 26)) : 2)
                                    <rect @class(['has-count' => $count > 0]) x="{{ $index * 9.5 }}" y="{{ 28 - $barHeight }}" width="7" height="{{ $barHeight }}" rx="1"></rect>
                                @endforeach
                            </svg>
                        </span>

                        <span class="issue-count">{{ number_format($combinedCrashReport->getOccurrenceCount()) }}</span>
                        <span class="issue-time col-time" title="{{ $latestOccurrence }}">{{ $latestOccurrence?->diffForHumans(short: true) }}</span>
                    </a>
                    @if($combinedCrashReport->crash_reports_count > 1)
                        <template data-split-options="{{ $combinedCrashReport->id }}">
                            @include('crash.partials.split-options', [
                                'crashReports' => $combinedCrashReport->crashReports,
                                'sharedLineCount' => $crashReportCombiner->sharedLineCount($combinedCrashReport->crashReports->pluck('trace')),
                                'selectedTraceHashes' => $failedCombinationId === $combinedCrashReport->id ? old('reports', []) : [],
                            ])
                        </template>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    @if($combinedCrashReports->isNotEmpty())
        <div class="list-foot">
            <span>
                Showing {{ $combinedCrashReports->firstItem() }}–{{ $combinedCrashReports->lastItem() }} of {{ number_format($combinedCrashReports->total()) }}
                <span class="keyboard-hint ms-3 col-hide-sm"><kbd>J</kbd><kbd>K</kbd> move <kbd>Enter</kbd> open <kbd>/</kbd> search · right-click for actions</span>
            </span>
            {{ $combinedCrashReports->onEachSide(1)->links('pagination::bootstrap-5') }}
        </div>
    @endif
@endsection

@push('modals')
    <div class="context-menu" id="issueMenu" role="menu" aria-label="Crash report actions" hidden>
        <button type="button" class="context-menu-item" role="menuitem" data-action="handled">
            <i class="bi bi-check2" aria-hidden="true"></i><span>Mark handled</span>
        </button>
        <button type="button" class="context-menu-item" role="menuitem" data-action="muted">
            <i class="bi bi-bell-slash" aria-hidden="true"></i><span>Mute</span>
        </button>
        <button type="button" class="context-menu-item" role="menuitem" data-action="merge">
            <i class="bi bi-intersect" aria-hidden="true"></i><span>Merge into…</span>
        </button>
        <button type="button" class="context-menu-item" role="menuitem" data-action="split">
            <i class="bi bi-scissors" aria-hidden="true"></i><span>Split…</span>
        </button>
        <div class="context-menu-separator" role="separator"></div>
        <button type="button" class="context-menu-item is-danger" role="menuitem" data-action="delete">
            <i class="bi bi-trash3" aria-hidden="true"></i><span>Delete…</span>
        </button>
    </div>

    <div class="modal fade" id="mergeModal" tabindex="-1" aria-labelledby="mergeModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post">
                @csrf
                <input type="hidden" name="from" value="index">
                <input type="hidden" name="combined" value="">
                <div class="modal-header">
                    <span class="modal-icon modal-icon-accent" aria-hidden="true"><i class="bi bi-intersect"></i></span>
                    <h2 class="modal-title" id="mergeModalTitle">Merge crash report <span data-fill="id"></span></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="delete-target" data-fill="title"></p>
                    <p>
                        Moves all <strong data-fill="reports"></strong> and comments into another crash report, then removes
                        <span data-fill="id"></span>. New reports of this crash will land in the other one.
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
                        <i class="bi bi-intersect" aria-hidden="true"></i><span>Merge</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="splitModal" tabindex="-1" aria-labelledby="splitModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content" method="post">
                @csrf
                <input type="hidden" name="from" value="index">
                <input type="hidden" name="combined" value="">
                <div class="modal-header">
                    <span class="modal-icon modal-icon-accent" aria-hidden="true"><i class="bi bi-scissors"></i></span>
                    <h2 class="modal-title" id="splitModalTitle">Split crash report <span data-fill="id"></span></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Select the coalesced reports that are a different crash. They move into a new crash report with the same handled state; comments stay here.</p>
                    <fieldset class="split-options">
                        <legend class="visually-hidden">Coalesced reports to split off</legend>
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

    <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post">
                @csrf
                @method('DELETE')
                <input type="hidden" name="from" value="index">
                <div class="modal-header">
                    <span class="modal-icon" aria-hidden="true"><i class="bi bi-trash3"></i></span>
                    <h2 class="modal-title" id="deleteModalTitle">Delete crash report <span data-fill="id"></span>?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="delete-target" data-fill="title"></p>
                    <p>
                        This permanently removes <strong data-fill="reports"></strong> and <strong data-fill="occurrences"></strong>,
                        including comments. This cannot be undone.
                    </p>
                    <p class="mb-0 text-muted-soft">If the same crash is reported again, it will show up as a new crash report.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger-solid">
                        <i class="bi bi-trash3" aria-hidden="true"></i><span>Delete crash report</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Bootstrap's data API opens these; the context menu clicks them after filling in the modal. --}}
    <button type="button" class="d-none" data-bs-toggle="modal" data-bs-target="#mergeModal" data-open-modal="merge"></button>
    <button type="button" class="d-none" data-bs-toggle="modal" data-bs-target="#splitModal" data-open-modal="split"></button>
    <button type="button" class="d-none" data-bs-toggle="modal" data-bs-target="#deleteModal" data-open-modal="delete"></button>
@endpush

@push('scripts')
    <script>
        const searchInput = document.getElementById('search')
        let searchTimeout = null

        document.getElementById('versionFilter').addEventListener('change', function () {
            this.form.submit()
        })

        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimeout)
            searchTimeout = setTimeout(() => searchInput.form.submit(), 500)
        })

        const issues = Array.from(document.querySelectorAll('#issueList .issue'))

        document.addEventListener('keydown', function (event) {
            const isTyping = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)

            if (event.key === '/' && ! isTyping) {
                event.preventDefault()
                searchInput.focus()
                searchInput.select()
                return
            }

            if (event.key === 'Escape' && document.activeElement === searchInput) {
                searchInput.blur()
                return
            }

            if (isTyping || event.metaKey || event.ctrlKey || event.altKey || issues.length === 0) {
                return
            }

            if (event.key === 'j' || event.key === 'k') {
                event.preventDefault()
                const currentIndex = issues.indexOf(document.activeElement)
                const step = event.key === 'j' ? 1 : -1
                const nextIndex = currentIndex === -1 ? 0 : Math.min(issues.length - 1, Math.max(0, currentIndex + step))
                issues[nextIndex].focus()
                issues[nextIndex].scrollIntoView({ block: 'nearest' })
            }
        })

        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        const issueMenu = document.getElementById('issueMenu')
        const menuItems = Array.from(issueMenu.querySelectorAll('[role="menuitem"]'))
        const modals = {
            merge: document.getElementById('mergeModal'),
            split: document.getElementById('splitModal'),
            delete: document.getElementById('deleteModal'),
        }
        let menuIssue = null

        function visibleMenuItems () {
            return menuItems.filter(item => ! item.hidden)
        }

        function openMenu (issue, x, y) {
            menuIssue = issue
            issues.forEach(other => other.classList.toggle('is-context', other === issue))

            const isHandled = issue.dataset.handled === 'true'
            const handledItem = issueMenu.querySelector('[data-action="handled"]')
            handledItem.querySelector('.bi').className = 'bi ' + (isHandled ? 'bi-arrow-counterclockwise' : 'bi-check2')
            handledItem.querySelector('span').innerText = isHandled ? 'Mark unhandled' : 'Mark handled'
            issueMenu.querySelector('[data-action="split"]').hidden = Number(issue.dataset.reportCount) < 2

            const isMuted = issue.dataset.muted === 'true'
            const mutedItem = issueMenu.querySelector('[data-action="muted"]')
            mutedItem.querySelector('.bi').className = 'bi ' + (isMuted ? 'bi-bell' : 'bi-bell-slash')
            mutedItem.querySelector('span').innerText = isMuted ? 'Unmute' : 'Mute'

            issueMenu.hidden = false
            const menuRect = issueMenu.getBoundingClientRect()
            issueMenu.style.left = Math.max(8, Math.min(x, window.innerWidth - menuRect.width - 8)) + 'px'
            issueMenu.style.top = Math.max(8, Math.min(y, window.innerHeight - menuRect.height - 8)) + 'px'
            visibleMenuItems()[0].focus()
        }

        function closeMenu (restoreFocus = false) {
            if (issueMenu.hidden) {
                return
            }

            issueMenu.hidden = true
            issues.forEach(issue => issue.classList.remove('is-context'))

            if (restoreFocus && menuIssue) {
                menuIssue.focus()
            }
        }

        issues.forEach(issue => {
            issue.addEventListener('contextmenu', function (event) {
                if (event.shiftKey) {
                    return
                }

                event.preventDefault()

                const isFromKeyboard = event.button !== 2 || (event.clientX === 0 && event.clientY === 0)
                const issueRect = issue.getBoundingClientRect()

                openMenu(issue, isFromKeyboard ? issueRect.left + 48 : event.clientX, isFromKeyboard ? issueRect.top + 24 : event.clientY)
            })
        })

        document.addEventListener('pointerdown', function (event) {
            if (! issueMenu.contains(event.target)) {
                closeMenu()
            }
        })
        issueMenu.addEventListener('focusout', function (event) {
            if (event.relatedTarget && ! issueMenu.contains(event.relatedTarget)) {
                closeMenu()
            }
        })
        window.addEventListener('resize', () => closeMenu())
        window.addEventListener('scroll', () => closeMenu(), true)
        window.addEventListener('blur', () => closeMenu())

        issueMenu.addEventListener('keydown', function (event) {
            const items = visibleMenuItems()
            const currentIndex = items.indexOf(document.activeElement)

            if (event.key === 'Escape' || event.key === 'Tab') {
                event.preventDefault()
                closeMenu(true)
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault()
                const step = event.key === 'ArrowDown' ? 1 : -1
                items[(currentIndex + step + items.length) % items.length].focus()
            } else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault()
                items[event.key === 'Home' ? 0 : items.length - 1].focus()
            }
        })

        function fillModal (modal, issue, action) {
            const form = modal.querySelector('form')

            form.action = issue.dataset[action + 'Url']
            const combinedInput = form.querySelector('[name="combined"]')

            if (combinedInput) {
                combinedInput.value = issue.dataset.combination
            }
            modal.querySelectorAll('[data-fill="id"]').forEach(element => element.innerText = '#' + issue.dataset.combination)
            modal.querySelectorAll('[data-fill="title"]').forEach(element => element.innerText = issue.dataset.title)
            modal.querySelectorAll('[data-fill="reports"]').forEach(element => element.innerText = issue.dataset.reportLabel)
            modal.querySelectorAll('[data-fill="occurrences"]').forEach(element => element.innerText = issue.dataset.occurrenceLabel)
        }

        function openModal (action, issue, { keepErrors = false } = {}) {
            const modal = modals[action]

            if (! keepErrors) {
                modal.querySelectorAll('.is-invalid').forEach(element => element.classList.remove('is-invalid'))
                modal.querySelectorAll('.invalid-feedback, .alert-danger').forEach(element => element.remove())
            }

            fillModal(modal, issue, action)

            if (action === 'merge' && ! keepErrors) {
                modal.querySelector('#mergeTarget').value = ''
            }

            if (action === 'split') {
                const template = document.querySelector('[data-split-options="' + issue.dataset.combination + '"]')
                const fieldset = modal.querySelector('.split-options')
                fieldset.querySelectorAll('.split-option').forEach(option => option.remove())
                fieldset.append(template.content.cloneNode(true))
                fieldset.querySelectorAll('input[name="reports[]"]').forEach(checkbox => checkbox.addEventListener('change', updateSplitSubmit))
                updateSplitSubmit()
            }

            document.querySelector('[data-open-modal="' + action + '"]').click()
        }

        function updateSplitSubmit () {
            const checkboxes = Array.from(modals.split.querySelectorAll('input[name="reports[]"]'))
            const selectedCount = checkboxes.filter(checkbox => checkbox.checked).length
            const splitSubmit = modals.split.querySelector('#splitSubmit')

            splitSubmit.disabled = selectedCount === 0 || selectedCount === checkboxes.length
            splitSubmit.querySelector('span').innerText = selectedCount === checkboxes.length
                ? 'Leave at least one'
                : (selectedCount > 1 ? 'Split off ' + selectedCount + ' reports' : 'Split off')
        }

        function setStatusIcon (issue, isHandled) {
            const statusIcon = issue.querySelector('.status-icon')

            statusIcon.classList.toggle('is-handled', isHandled)
            statusIcon.classList.toggle('is-unhandled', ! isHandled)
            statusIcon.title = isHandled ? 'Handled' : 'Unhandled'
            statusIcon.querySelector('.bi').className = 'bi ' + (isHandled ? 'bi-check-circle-fill' : 'bi-record-circle')
            statusIcon.querySelector('.visually-hidden').innerText = isHandled ? 'Handled' : 'Unhandled'
        }

        function toggleHandled (issue) {
            const willBeHandled = issue.dataset.handled !== 'true'

            fetch(issue.dataset.handledUrl, {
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

                    issue.dataset.handled = willBeHandled.toString()
                    setStatusIcon(issue, willBeHandled)
                    issue.classList.toggle('is-resolved', willBeHandled && {{ $showHandled || $showMuted ? 'false' : 'true' }})
                })
                .catch(error => console.log(error))
        }

        function toggleMuted (issue) {
            const willBeMuted = issue.dataset.muted !== 'true'

            fetch(issue.dataset.mutedUrl, {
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

                    issue.dataset.muted = willBeMuted.toString()
                    issue.querySelector('[data-muted-chip]').hidden = ! willBeMuted
                    issue.classList.toggle('is-resolved', {{ $showMuted ? '! willBeMuted' : ($showHandled ? 'false' : 'willBeMuted') }})
                })
                .catch(error => console.log(error))
        }

        menuItems.forEach(item => {
            item.addEventListener('click', function () {
                const issue = menuIssue
                const action = item.dataset.action

                closeMenu(action === 'handled' || action === 'muted')

                if (action === 'handled') {
                    toggleHandled(issue)
                } else if (action === 'muted') {
                    toggleMuted(issue)
                } else {
                    openModal(action, issue)
                }
            })
        })

        modals.merge.addEventListener('shown.bs.modal', () => modals.merge.querySelector('#mergeTarget').focus())
        modals.delete.addEventListener('shown.bs.modal', () => modals.delete.querySelector('[data-bs-dismiss="modal"].btn').focus())
        Object.values(modals).forEach(modal => {
            modal.addEventListener('hidden.bs.modal', () => menuIssue?.focus())
            modal.querySelector('form').addEventListener('submit', function () {
                const submitButton = this.querySelector('[type="submit"]')
                submitButton.disabled = true
                submitButton.querySelector('span').innerText = { mergeModal: 'Merging…', splitModal: 'Splitting…', deleteModal: 'Deleting…' }[modal.id]
            })
        })

        @if($failedCombinationId && ($errors->has('target') || $errors->has('reports') || $errors->has('reports.*')))
            {
                const failedIssue = document.querySelector('[data-combination="{{ $failedCombinationId }}"]')

                if (failedIssue) {
                    menuIssue = failedIssue
                    openModal('{{ $errors->has('target') ? 'merge' : 'split' }}', failedIssue, { keepErrors: true })
                }
            }
        @endif
    </script>
@endpush
