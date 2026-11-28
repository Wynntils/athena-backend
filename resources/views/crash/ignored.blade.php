<?php
/**
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\IgnoredTraceFragment> $ignoredTraceFragments
 * @var \Illuminate\Support\Collection<int, int> $existingMatchCounts
 */
?>

@extends('layouts.app')

@section('title', 'Ignore list')

@push('header')
    <link rel="stylesheet" href="{{ asset('css/crash.css') }}">
@endpush

@section('content')
    <div class="page-head">
        <div>
            <h1 class="page-title">Ignore list</h1>
            <p class="page-sub">Crash reports whose trace contains any of these are discarded when the mod reports them. Existing reports are left alone.</p>
        </div>
    </div>

    @include('crash.partials.flash')

    <section class="section" aria-labelledby="addHeading">
        <div class="section-head">
            <h2 class="section-title" id="addHeading">Ignore a trace fragment</h2>
        </div>
        <form class="ignore-form" method="post" action="{{ route('crash.ignored.store') }}">
            @csrf
            <div class="ignore-form-field">
                <label for="fragment" class="form-label">Trace contains</label>
                <input type="text" class="form-control font-monospace @error('fragment') is-invalid @enderror" id="fragment" name="fragment"
                       value="{{ old('fragment') }}" placeholder="com.example.othermod" autocomplete="off" required maxlength="255">
                @error('fragment')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="ignore-form-field">
                <label for="reason" class="form-label">Reason <span class="text-muted-soft">(optional)</span></label>
                <input type="text" class="form-control @error('reason') is-invalid @enderror" id="reason" name="reason"
                       value="{{ old('reason') }}" placeholder="Why these crashes are not ours to fix" autocomplete="off" maxlength="255">
                @error('reason')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="ignore-form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-slash-circle" aria-hidden="true"></i><span>Ignore</span>
                </button>
            </div>
        </form>
    </section>

    <section class="section" aria-labelledby="listHeading">
        <div class="section-head">
            <h2 class="section-title" id="listHeading">Ignored <span class="count">{{ $ignoredTraceFragments->count() }}</span></h2>
        </div>
        @if($ignoredTraceFragments->isEmpty())
            <div class="empty-state">
                <i class="bi bi-slash-circle" aria-hidden="true"></i>
                <h2>Nothing is ignored</h2>
                <p class="mb-0">Every crash the mod reports is stored.</p>
            </div>
        @else
            <div class="table-card">
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Trace contains</th>
                            <th class="col-hide-sm">Reason</th>
                            <th class="num">Ignored</th>
                            <th class="col-hide-sm">Last ignored</th>
                            <th class="num col-hide-sm">Existing reports</th>
                            <th><span class="visually-hidden">Actions</span></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($ignoredTraceFragments as $ignoredTraceFragment)
                            <tr>
                                <td>
                                    <span class="mono">{{ $ignoredTraceFragment->fragment }}</span>
                                    <div class="ignore-added">Added {{ $ignoredTraceFragment->created_by ? 'by '.$ignoredTraceFragment->created_by.' ' : '' }}{{ $ignoredTraceFragment->created_at->diffForHumans() }}</div>
                                </td>
                                <td class="col-hide-sm">{{ $ignoredTraceFragment->reason ?? '—' }}</td>
                                <td class="num">{{ number_format($ignoredTraceFragment->ignored_count) }}</td>
                                <td class="col-hide-sm text-nowrap" title="{{ $ignoredTraceFragment->last_ignored_at }}">{{ $ignoredTraceFragment->last_ignored_at?->diffForHumans() ?? 'Never' }}</td>
                                <td class="num col-hide-sm">
                                    @if($existingMatchCounts[$ignoredTraceFragment->id] > 0)
                                        <a href="{{ route('crash.index', ['showHandled' => 'on', 'search' => $ignoredTraceFragment->fragment]) }}">{{ number_format($existingMatchCounts[$ignoredTraceFragment->id]) }}</a>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td class="text-end">
                                    <form method="post" action="{{ route('crash.ignored.destroy', ['ignoredTraceFragment' => $ignoredTraceFragment]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-ghost btn-sm" aria-label="Stop ignoring {{ $ignoredTraceFragment->fragment }}">
                                            <i class="bi bi-x-lg" aria-hidden="true"></i><span>Stop ignoring</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </section>
@endsection
