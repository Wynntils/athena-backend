<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreIgnoredTraceFragmentRequest;
use App\Models\CrashReport;
use App\Models\IgnoredTraceFragment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Manages the trace fragments that make incoming crash reports get discarded.
 */
class IgnoredTraceFragmentController extends Controller
{
    public function index(): Response
    {
        $ignoredTraceFragments = IgnoredTraceFragment::query()->orderBy('fragment')->get();

        $existingMatchCounts = $ignoredTraceFragments->mapWithKeys(static fn (IgnoredTraceFragment $ignoredTraceFragment): array => [
            $ignoredTraceFragment->id => CrashReport::query()->where('trace', 'like', '%'.addcslashes($ignoredTraceFragment->fragment, '%_\\').'%')->count(),
        ]);

        return response()->view('crash.ignored', [
            'ignoredTraceFragments' => $ignoredTraceFragments,
            'existingMatchCounts' => $existingMatchCounts,
        ]);
    }

    public function store(StoreIgnoredTraceFragmentRequest $request): RedirectResponse
    {
        $ignoredTraceFragment = IgnoredTraceFragment::query()->create([
            'fragment' => $request->validated('fragment'),
            'reason' => $request->validated('reason'),
            'created_by' => $request->user()->username,
        ]);

        return redirect()
            ->route('crash.ignored.index')
            ->with('status', sprintf('New crash reports containing “%s” will be ignored.', $ignoredTraceFragment->fragment));
    }

    public function destroy(IgnoredTraceFragment $ignoredTraceFragment): RedirectResponse
    {
        $ignoredTraceFragment->delete();

        return redirect()
            ->route('crash.ignored.index')
            ->with('status', sprintf('Crash reports containing “%s” are no longer ignored.', $ignoredTraceFragment->fragment));
    }
}
