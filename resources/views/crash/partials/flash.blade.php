<?php
/**
 * @var bool $fromIndex Whether an undo should come back to the index instead of opening the crash report
 */
?>

@if(session('status'))
    <div class="alert flash d-flex align-items-center gap-2 mb-3" role="status">
        <i class="bi bi-check2-circle" style="color: var(--accent-text)" aria-hidden="true"></i>
        <span class="flash-text">{{ session('status') }}</span>
        @if(session('undo_action'))
            <form method="post" action="{{ route('crash.action.undo', ['crashReportAction' => session('undo_action')]) }}" class="ms-auto">
                @csrf
                @if($fromIndex ?? false)
                    <input type="hidden" name="from" value="index">
                @endif
                <button type="submit" class="btn btn-secondary btn-sm">
                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Undo</span>
                </button>
            </form>
        @endif
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        {{ session('error') }}
    </div>
@endif
