<?php

namespace App\Http\Controllers;

use App\Http\Libraries\Notifications;
use App\Http\Requests\MergeCombinedCrashReportRequest;
use App\Http\Requests\SplitCombinedCrashReportRequest;
use App\Http\Resources\CrashReportResource;
use App\Models\CombinedCrashReport;
use App\Models\CrashReport;
use App\Models\CrashReportAction;
use App\Models\IgnoredTraceFragment;
use App\Services\CrashReportCombiner;
use DiscordWebhook\EmbedColor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CrashReportController extends Controller
{
    public function __construct(private readonly CrashReportCombiner $crashReportCombiner) {}

    /**
     * Submit a crash report
     */
    public function report(Request $request): CrashReportResource
    {
        $this->validate($request, [
            'trace' => 'required|string',
        ]);

        $trace = $request->post('trace');

        if (IgnoredTraceFragment::matchAndRecord($trace) !== null) {
            return new CrashReportResource([
                'message' => 'Crash report ignored.',
                'hash' => null,
            ]);
        }

        // Get version from user agent
        $versionString = str($request->userAgent());

        if ($versionString->contains('\\')) {
            $version = $versionString->replace(['Wynntils', ' Artemis', '\\'], '');
        } else {
            $version = $versionString->toString();
        }

        // Replace mixin names with a generic name for the hash
        $replacementPattern = '/\$[a-z]{3}\d+(\$wynntils)?\$[A-z]+/';

        $traceStringToMd5 = str($trace)->replaceMatches($replacementPattern, 'MIXIN')->toString();

        $traceHash = md5($traceStringToMd5);

        // Find or create the error report with the same hash
        $crashReport = CrashReport::firstOrCreate([
            'trace_hash' => $traceHash,
        ], [
            'trace' => $trace,
            'occurrences' => [
                [
                    'version' => $version,
                    'time' => now(),
                    'user_agent' => $request->userAgent(),
                ],
            ],
        ]);

        // If the error report already existed, update its attributes
        if (! $crashReport->wasRecentlyCreated) {
            $crashReport->occurrences = array_merge($crashReport->occurrences, [
                [
                    'version' => $version,
                    'time' => now(),
                    'user_agent' => $request->userAgent(),
                ],
            ]);
            $crashReport->save();
        }

        $combinedCrashReport = $this->crashReportCombiner->attach($crashReport, (string) $version);

        if ($crashReport->wasRecentlyCreated && ! $combinedCrashReport->isMuted()) {
            if (app()->environment('production')) {
                // If the error report was just created, log it
                Notifications::crash(
                    title: 'A new crash report was logged',
                    description: sprintf(
                        "**[%s](%s)**\n ```%s```",
                        $crashReport->trace_hash,
                        route('crash.view', $crashReport->trace_hash),
                        // limit the length of the trace to 500 characters
                        str($crashReport->trace)->limit(500)->toString()
                    ),
                    color: EmbedColor::RED
                );
            }
        }

        return new CrashReportResource([
            'message' => 'Crash report logged successfully.',
            'hash' => $crashReport->trace_hash,
        ]);
    }

    public function setHandled(Request $request, CombinedCrashReport $combinedCrashReport): JsonResponse
    {
        $this->crashReportCombiner->setHandled($combinedCrashReport, $request->input('handled') === 'true');

        return response()->json([
            'success' => true,
            'handled_version' => $combinedCrashReport->handled_version,
        ]);
    }

    /**
     * Muted combinations are hidden from the unhandled list and never alert Discord, but still collect occurrences.
     */
    public function setMuted(Request $request, CombinedCrashReport $combinedCrashReport): JsonResponse
    {
        $isMuted = $request->input('muted') === 'true';

        $combinedCrashReport->muted_at = $isMuted ? now() : null;
        $combinedCrashReport->muted_by = $isMuted ? $request->user()->username : null;
        $combinedCrashReport->timestamps = false;
        $combinedCrashReport->save();

        return response()->json([
            'success' => true,
            'muted' => $isMuted,
            'muted_by' => $combinedCrashReport->muted_by,
        ]);
    }

    public function addComment(Request $request, CombinedCrashReport $combinedCrashReport): JsonResponse
    {
        $this->validate($request, [
            'comment' => 'required|string',
        ]);

        // Comment is going to be html, so we need to sanitize it, remove any javascript
        $request->merge(['comment' => strip_tags($request->input('comment'), ['b', 'i', 'u', 's', 'a', 'br', 'p', 'ul', 'ol', 'li', 'img', 'pre', 'code', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr'])]);

        // remove any on handler attributes
        $request->merge(['comment' => str($request->input('comment'))->replaceMatches('/on[A-z]+="[^"]+"/', '')->toString()]);

        $now = now();

        $newComment = [
            'id' => $now->timestamp,
            'user' => $request->user()->username,
            'user_id' => $request->user()->id,
            'time' => $now,
            'comment' => $request->input('comment'),
        ];

        $combinedCrashReport->comments = array_merge($combinedCrashReport->comments ?? [], [$newComment]);
        $combinedCrashReport->timestamps = false;
        $combinedCrashReport->save();

        return response()->json(['success' => true, 'comment' => array_merge($newComment, ['time' => $now->toDateTimeString()])]);
    }

    public function deleteComment(Request $request, CombinedCrashReport $combinedCrashReport): JsonResponse
    {
        $this->validate($request, [
            'commentId' => 'required|integer',
        ]);

        $commentId = (string) $request->input('commentId');

        $combinedCrashReport->comments = array_values(array_filter(
            $combinedCrashReport->comments ?? [],
            static function (array $comment) use ($commentId): bool {
                return (string) $comment['id'] !== $commentId;
            }
        ));

        $combinedCrashReport->timestamps = false;
        $combinedCrashReport->save();

        return response()->json(['success' => true, 'comments' => $combinedCrashReport->comments]);
    }

    /**
     * Delete an invalid combined crash report together with its coalesced reports and their occurrences.
     */
    public function destroy(Request $request, CombinedCrashReport $combinedCrashReport): RedirectResponse
    {
        $combinedCrashReport->load('crashReports');

        $deletedSummary = sprintf(
            'Deleted crash report #%d (%s, %s).',
            $combinedCrashReport->id,
            trans_choice('{1} :count coalesced report|[2,*] :count coalesced reports', $combinedCrashReport->crashReports->count()),
            trans_choice('{1} :count occurrence|[2,*] :count occurrences', $combinedCrashReport->getOccurrenceCount()),
        );

        DB::transaction(static function () use ($combinedCrashReport): void {
            $combinedCrashReport->crashReports()->delete();
            $combinedCrashReport->delete();
        });

        Cache::forget('crash-reports:versions');

        $redirect = $request->input('from') === 'index' ? redirect()->back() : redirect()->route('crash.index');

        return $redirect->with('status', $deletedSummary);
    }

    /**
     * Merge this combined crash report into another one, e.g. when automatic combining kept the same crash apart.
     */
    public function merge(MergeCombinedCrashReportRequest $request, CombinedCrashReport $combinedCrashReport): RedirectResponse
    {
        $target = $request->targetCombinedCrashReport();
        $action = $this->crashReportCombiner->merge($combinedCrashReport, $target, $request->user());

        return $this->redirectAfterAction($request, $target)
            ->with('status', sprintf('Merged crash report #%d into #%d.', $combinedCrashReport->id, $target->id))
            ->with('undo_action', $action->id);
    }

    /**
     * Split the selected coalesced reports off into a new combined crash report, e.g. when unrelated crashes were combined.
     */
    public function split(SplitCombinedCrashReportRequest $request, CombinedCrashReport $combinedCrashReport): RedirectResponse
    {
        $crashReports = $request->selectedCrashReports();
        $action = $this->crashReportCombiner->split($combinedCrashReport, $crashReports, $request->user());
        $newCombinedCrashReport = CombinedCrashReport::query()->findOrFail($action->payload['new_id']);

        return $this->redirectAfterAction($request, $newCombinedCrashReport)
            ->with('status', sprintf(
                'Split %s off crash report #%d into #%d.',
                trans_choice('{1} :count coalesced report|[2,*] :count coalesced reports', $crashReports->count()),
                $combinedCrashReport->id,
                $newCombinedCrashReport->id,
            ))
            ->with('undo_action', $action->id);
    }

    /**
     * Reverse a merge or split, as long as nothing later changed the same crash reports.
     */
    public function undo(Request $request, CrashReportAction $crashReportAction): RedirectResponse
    {
        $blockedReason = $this->crashReportCombiner->undoBlockedReason($crashReportAction);

        if ($blockedReason !== null) {
            return redirect()->back()->with('error', 'Could not undo: '.$blockedReason);
        }

        $combinedCrashReport = $this->crashReportCombiner->undo($crashReportAction, $request->user());

        return $this->redirectAfterAction($request, $combinedCrashReport)
            ->with('status', sprintf('Undone: %s %s.', $crashReportAction->username ?? 'someone', $crashReportAction->describe()));
    }

    /**
     * Actions started from the index's context menu return to the index, keeping its filters and page.
     */
    private function redirectAfterAction(Request $request, CombinedCrashReport $destination): RedirectResponse
    {
        if ($request->input('from') === 'index') {
            return redirect()->back();
        }

        return redirect()->route('crash.combined.view', ['combinedCrashReport' => $destination]);
    }

    /**
     * Old links point at a single coalesced report; send them to its combined report with that report selected.
     */
    public function view(CrashReport $crashReport): RedirectResponse
    {
        if ($crashReport->combined_crash_report_id === null) {
            $this->crashReportCombiner->attach($crashReport, null);
        }

        return redirect()->route('crash.combined.view', [
            'combinedCrashReport' => $crashReport->combined_crash_report_id,
            'report' => $crashReport->trace_hash,
        ]);
    }

    public function viewCombined(Request $request, CombinedCrashReport $combinedCrashReport): Response
    {
        $combinedCrashReport->load('crashReports');

        $crashReports = $combinedCrashReport->crashReports
            ->sortByDesc(static fn (CrashReport $crashReport): string => $crashReport->getLatestOccurrenceDate()->toIso8601String())
            ->values();

        $selectedCrashReport = $crashReports->firstWhere('trace_hash', $request->query('report')) ?? $crashReports->first();

        $actions = CrashReportAction::query()
            ->touchingCombination($combinedCrashReport->id)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (CrashReportAction $action): array => [
                'action' => $action,
                'blocked_reason' => $action->isUndone() ? null : $this->crashReportCombiner->undoBlockedReason($action),
            ]);

        return response()
            ->view('crash.view', [
                'combinedCrashReport' => $combinedCrashReport,
                'crashReports' => $crashReports,
                'selectedCrashReport' => $selectedCrashReport,
                'sharedLineCount' => $this->crashReportCombiner->sharedLineCount($crashReports->pluck('trace')),
                'actions' => $actions,
            ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function index(Request $request): Response
    {
        // get showHandled parameter will be either "on" or "1" or "0"
        $showHandled = $request->input('showHandled') === 'on'
            || $request->input('showHandled') === '1';

        $combinedCrashReports = CombinedCrashReport::query()
            ->with('crashReports:id,combined_crash_report_id,trace_hash,trace,occurrences')
            ->withCount('crashReports');

        $showMuted = $request->input('muted') === 'only';

        if ($showMuted) {
            $combinedCrashReports->muted();
        } elseif (! $showHandled) {
            $combinedCrashReports->unhandled()->notMuted();
        }

        if ($search = $request->input('search')) {
            $combinedCrashReports->whereHas('crashReports', function ($query) use ($search) {
                $query->where('trace', 'like', "%{$search}%")
                    ->orWhere('trace_hash', 'like', "%{$search}%");
            });
        }

        $selectedVersion = (string) $request->input('version', '');

        if ($selectedVersion !== '' && $this->crashReportCombiner->isValidVersion($selectedVersion)) {
            $combinedCrashReports->withOccurrenceVersion($selectedVersion);
        } else {
            $selectedVersion = '';
        }

        $combinedCrashReports = $combinedCrashReports->orderByDesc('updated_at')->paginate(10)->withQueryString();

        return response()
            ->view('crash.index', [
                'combinedCrashReports' => $combinedCrashReports,
                'showHandled' => $showHandled,
                'showMuted' => $showMuted,
                'versions' => $this->crashReportCombiner->availableVersions(),
                'selectedVersion' => $selectedVersion,
            ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }
}
