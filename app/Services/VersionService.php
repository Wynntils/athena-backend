<?php

namespace App\Services;

use GrahamCampbell\GitHub\GitHubManager;
use Illuminate\Support\Collection;

class VersionService
{
    public function __construct(private GitHubManager $github) {}

    /**
     * Semver User Agent: Wynntils Artemis\\v0.0.4+MC-1.20.2 (client) FABRIC
     * BETA User Agent : Wynntils Artemis\\v0.0.4-beta.71+MC-1.20.2 (client) FABRIC
     * DEV User Agent: Wynntils Artemis\\v0.0.4-SNAPSHOT+MC-1.20.2 (dev) FABRIC
     *
     * @return array{client: string, dev: bool, modloader: ?string, mcVersion: ?string, stream: string}
     */
    public function parseUserAgent(?string $userAgent): array
    {
        $userAgent = str($userAgent)->lower();

        $mcVersion = null;
        if ($userAgent->contains('+')) {
            $mcVersion = (string) $userAgent->upper()->after('+MC-')->before(' ');
        }

        return [
            'client' => 'Artemis',
            'dev' => $userAgent->contains('dev'),
            'modloader' => $this->normalizeModloader((string) $userAgent->afterLast(' ')),
            'mcVersion' => $mcVersion,
            'stream' => $this->userAgentStream($userAgent),
        ];
    }

    /**
     * @return array{version: string, url: string, md5: string|null, changelog: string, supportedMcVersion?: string}|null
     */
    public function latest(?string $userAgent, string $stream): ?array
    {
        [
            'client' => $client,
            'modloader' => $modloader,
            'mcVersion' => $mcVersion,
            'stream' => $userAgentStream,
        ] = $this->parseUserAgent($userAgent);

        $requestedMcVersion = $mcVersion ? strtolower($mcVersion) : null;

        $stream = $this->resolveLatestStream($stream, $userAgentStream);

        $latest = $this->getReleases($client, $stream, 1, $requestedMcVersion)
            ->first(fn (array $release) => ! empty($release['assets']));

        if (! $latest) {
            return null;
        }

        $asset = $this->findAsset($latest, $modloader, $requestedMcVersion);

        if (! $asset) {
            return null;
        }

        $assetMd5 = $this->getCachedAssetMd5($client, $stream, $requestedMcVersion ?? 'unknown', $latest);

        $response = [
            'version' => (string) $latest['tag_name'],
            'url' => $asset['browser_download_url'],
            'md5' => $assetMd5[$asset['name']] ?? null,
            'changelog' => route('version.changelog', [$latest['tag_name']]),
        ];

        if ($requestedMcVersion) {
            $response['supportedMcVersion'] = $requestedMcVersion;
        } elseif (str($asset['name'])->contains('+MC-')) {
            $response['supportedMcVersion'] = (string) str($asset['name'])->after('+MC-')->before('.jar');
        }

        return $response;
    }

    /**
     * @return array{version: string, changelog: string}|null
     */
    public function changelog(?string $userAgent, string $version): ?array
    {
        ['client' => $client] = $this->parseUserAgent($userAgent);

        $releases = $this->getReleases($client, $this->changelogStream($version));

        if ($version === 'latest') {
            $version = $releases->first()['tag_name'];
        }

        $release = $releases->firstWhere('tag_name', $version);

        if (! $release) {
            return null;
        }

        return [
            'version' => $release['tag_name'],
            'changelog' => $this->cleanChangelog($release['body']),
        ];
    }

    public function downloadUrl(string $stream, string $modloader = 'fabric'): ?string
    {
        $modloader = $this->normalizeModloader(strtolower($modloader));

        $latest = $this->getReleases('Artemis', $stream)->first();

        if (! $latest) {
            return null;
        }

        $asset = collect($latest['assets'])->first(function (array $asset) use ($modloader) {
            $name = (string) $asset['name'];

            return ! $this->isSourceJar($name)
                && str_contains(strtolower($name), strtolower((string) $modloader));
        });

        return $asset['browser_download_url'] ?? null;
    }

    /**
     * @return array{error: string}|array{from: string, to: string, changelogs: array<string, string>}
     */
    public function changelogBetween(?string $userAgent, string $fromQuery, string $toQuery): array
    {
        ['client' => $client] = $this->parseUserAgent($userAgent);

        $stream = $this->changelogStream($fromQuery);
        $releases = $this->getReleases($client, $stream);

        $from = $releases->firstWhere('tag_name', $fromQuery);
        $to = $releases->firstWhere('tag_name', $toQuery);

        if (! $from || ! $to) {
            $page = 1;
            do {
                $search = $this->getReleases($client, $stream, ++$page);
                $from ??= $search->firstWhere('tag_name', $fromQuery);
                $to ??= $search->firstWhere('tag_name', $toQuery);
                $releases = $releases->merge($search);
            } while ((! $from || ! $to) && $search->count() > 0);

            if (! $from || ! $to) {
                return ['error' => match (true) {
                    ! $from && ! $to => 'No releases found for these versions',
                    ! $from => 'No release found for the from version',
                    default => 'No release found for the to version',
                }];
            }
        }

        $changelogs = [];

        foreach ($releases->reverse() as $release) {
            $tag = $release['tag_name'];

            if (version_compare($tag, $from['tag_name'], '<=')) {
                continue;
            }

            if (version_compare($tag, $to['tag_name'], '>')) {
                break;
            }

            $changelogs[$tag] = $this->cleanChangelog($release['body']);
        }

        return [
            'from' => $from['tag_name'],
            'to' => $to['tag_name'],
            'changelogs' => $changelogs,
        ];
    }

    /**
     * @param  array{assets: array<int, array{name: string, browser_download_url: string}>}  $release
     * @return array{name: string, browser_download_url: string}|null
     */
    private function findAsset(array $release, ?string $modloader, ?string $requestedMcVersion): ?array
    {
        $candidateAssets = collect($release['assets'])->filter(function (array $asset) use ($modloader, $requestedMcVersion) {
            $name = str($asset['name']);

            if ($this->isSourceJar($name) || ! $name->contains($modloader)) {
                return false;
            }

            if (! $requestedMcVersion) {
                return true;
            }

            return $this->isCompatibleMinecraftVersion($this->assetMinecraftVersion($asset['name']), $requestedMcVersion);
        });

        return $candidateAssets->first(
            fn (array $asset) => $this->assetMinecraftVersion($asset['name']) === $requestedMcVersion
        ) ?? $candidateAssets->first();
    }

    private function cleanChangelog(?string $body): string
    {
        return str($body)
            ->replaceMatches('/\[(.*?)\]\(.*?\)/', '$1')
            ->replaceMatches('/\([0-9a-f]{7}\)/', '')
            ->replace("\r\n", "\n")
            ->value();
    }

    private function changelogStream(string $version): string
    {
        return str($version)->contains(['alpha', 'beta']) ? 'ce' : 're';
    }

    private function normalizeModloader(?string $modloader): ?string
    {
        return match (strtolower((string) $modloader)) {
            'forge' => 'neoforge',
            default => $modloader,
        };
    }

    private function assetMinecraftVersion(string $assetName): ?string
    {
        if (! preg_match('/\+MC-([0-9]+(?:\.[0-9]+)*)/i', $assetName, $matches)) {
            return null;
        }

        return strtolower($matches[1]);
    }

    /**
     * Minecraft's legacy scheme (1.21.11) requires an exact match, while the
     * year-based scheme (26.4, 26.4.1) treats hotfixes within one drop as compatible.
     */
    private function isCompatibleMinecraftVersion(?string $assetVersion, string $requestedVersion): bool
    {
        if ($assetVersion === null) {
            return false;
        }

        if ($assetVersion === $requestedVersion) {
            return true;
        }

        if ($this->isLegacyMinecraftVersion($assetVersion) || $this->isLegacyMinecraftVersion($requestedVersion)) {
            return false;
        }

        return $this->minecraftDrop($assetVersion) === $this->minecraftDrop($requestedVersion);
    }

    private function isLegacyMinecraftVersion(string $version): bool
    {
        return str_starts_with($version, '1.');
    }

    private function minecraftDrop(string $version): string
    {
        return implode('.', array_slice(explode('.', $version), 0, 2));
    }

    private function userAgentStream(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'pre-alpha') => 'pre-alpha',
            str_contains($userAgent, 'beta') => 'beta',
            str_contains($userAgent, ' alpha') || str_contains($userAgent, '-alpha') => 'alpha',
            str_contains($userAgent, ' rc') || str_contains($userAgent, '-rc') => 'rc',
            default => 'release',
        };
    }

    private function resolveLatestStream(string $requestedStream, string $userAgentStream): string
    {
        $normalized = strtolower($requestedStream);

        if (str_starts_with($normalized, 'v')) {
            $normalized = substr($normalized, 1);
        }

        return match ($normalized) {
            '', 'latest', 'ce' => $userAgentStream ?: 'release',
            're' => 'release',
            'pre-alpha', 'alpha', 'beta', 'rc', 'release' => $normalized,
            default => 'release',
        };
    }

    private function getReleases(string $repo, string $stream, int $page = 1, ?string $mcVersion = null): Collection
    {
        $stream = $this->normalizeReleaseStream($stream);

        if (! in_array($stream, ['ce', 'pre-alpha', 'alpha', 'beta', 'rc', 'release'])) {
            throw new \InvalidArgumentException('Invalid stream');
        }

        try {
            $cache = \Cache::remember('releases.'.$repo.'-'.$page, 300, function () use ($page, $repo) {
                return collect($this->github->repo()->releases()->all('Wynntils', $repo, [
                    'per_page' => 100,
                    'page' => $page,
                ]));
            });
            \Cache::put('releases.'.$repo.'.backup', $cache);
        } catch (\Exception $e) {
            $cache = \Cache::get('releases.'.$repo.'.backup', collect());
        }

        return $cache->filter(function (array $release) use ($mcVersion, $stream) {
            if ($mcVersion && ! $this->hasCompatibleAsset($release, strtolower($mcVersion))) {
                return false;
            }

            return $release['draft'] === false && match ($stream) {
                'release' => $release['prerelease'] === false,
                'ce' => $release['prerelease'] === true,
                'pre-alpha' => $release['prerelease'] === true && str_contains($release['tag_name'], 'pre-alpha'),
                'alpha' => $release['prerelease'] === true && str_contains($release['tag_name'], 'alpha') && ! str_contains($release['tag_name'], 'pre-alpha'),
                'beta' => $release['prerelease'] === true && str_contains($release['tag_name'], 'beta'),
                'rc' => $release['prerelease'] === true && str_contains($release['tag_name'], 'rc'),
            } && ! str($release['tag_name'])->upper()->contains('+MC-');
        })->sort(fn (array $a, array $b) => version_compare($b['tag_name'], $a['tag_name']));
    }

    /**
     * @param  array{assets: array<int, array{name: string}>}  $release
     */
    private function hasCompatibleAsset(array $release, string $requestedMcVersion): bool
    {
        return collect($release['assets'])->contains(function (array $asset) use ($requestedMcVersion) {
            $name = (string) $asset['name'];

            return ! $this->isSourceJar($name)
                && $this->isCompatibleMinecraftVersion($this->assetMinecraftVersion($name), $requestedMcVersion);
        });
    }

    private function normalizeReleaseStream(string $stream): string
    {
        return match (strtolower($stream)) {
            're', 'latest' => 'release',
            default => strtolower($stream),
        };
    }

    /**
     * @return array<string, string|false>
     */
    private function getCachedAssetMd5(string $client, string $stream, string $mcVersion, array $latest): array
    {
        $stream = $this->normalizeReleaseStream($stream);
        $tag = strtolower((string) $latest['tag_name']);
        $cacheKey = "version.md5.{$client}.{$stream}.{$mcVersion}.{$tag}";

        return \Cache::remember($cacheKey, 300, function () use ($latest) {
            $md5 = [];

            foreach ($latest['assets'] as $asset) {
                $md5[$asset['name']] = md5_file($asset['browser_download_url']);
            }

            return $md5;
        });
    }

    private function isSourceJar(string $assetName): bool
    {
        return str_ends_with(strtolower($assetName), '-sources.jar');
    }
}
