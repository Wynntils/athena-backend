<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChangelogBetweenResource;
use App\Http\Resources\VersionResource;
use App\Services\VersionService;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

#[Group('Version')]
class VersionController extends Controller
{
    public function __construct(private VersionService $versions) {}

    /**
     * Get the latest release for a stream
     */
    public function latest(Request $request, string $stream): JsonResponse
    {
        $latest = $this->versions->latest($request->userAgent(), $stream);

        if (! $latest) {
            return response()->json(['error' => 'No release found for this stream'], 404)
                ->header('Vary', 'User-Agent');
        }

        return (new VersionResource($latest))->response()->header('Vary', 'User-Agent');
    }

    #[ExcludeRouteFromDocs]
    public function changelog(Request $request, string $version): JsonResponse
    {
        $changelog = $this->versions->changelog($request->userAgent(), $version);

        if (! $changelog) {
            return response()->json(['error' => 'No release found for this version'], 404);
        }

        return response()->json($changelog);
    }

    #[ExcludeRouteFromDocs]
    public function download(string $version, string $stream, string $modloader = 'fabric'): RedirectResponse|JsonResponse
    {
        $url = $this->versions->downloadUrl($stream, $modloader);

        if (! $url) {
            return response()->json(['error' => 'No release found for this version'], 404);
        }

        return response()->redirectTo($url);
    }

    /**
     * Get changelogs between two versions
     */
    public function changelogBetween(Request $request, string $fromQuery, string $toQuery): ChangelogBetweenResource|JsonResponse
    {
        $changelogs = $this->versions->changelogBetween($request->userAgent(), $fromQuery, $toQuery);

        if (isset($changelogs['error'])) {
            return response()->json($changelogs, 404);
        }

        return new ChangelogBetweenResource($changelogs);
    }
}
