<?php

declare(strict_types=1);

namespace Support\ResponseCache;

use Domain\Projects\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Spatie\ResponseCache\CacheProfiles\CacheAllSuccessfulGetRequests;

/**
 * Only stores a page requested by its own URL, with at most an existing version. Otherwise a bot
 * could fill the cache with made-up query strings. Inertia also puts the requested URL in the
 * page, so a page stored from any other URL would show that one to every later visitor.
 */
final class CacheKnownUrls extends CacheAllSuccessfulGetRequests
{
    public function shouldCacheRequest(Request $request): bool
    {
        return parent::shouldCacheRequest($request)
            && $this->hasCanonicalPath($request)
            && $this->hasKnownQuery($request);
    }

    private function hasCanonicalPath(Request $request): bool
    {
        $segments = explode('/', trim($request->decodedPath(), '/'));

        return $request->getPathInfo() === '/'.implode('/', array_map(rawurlencode(...), $segments));
    }

    private function hasKnownQuery(Request $request): bool
    {
        $query = $request->getQueryString();

        if ($query === null) {
            return true;
        }

        $version = $request->query('version');
        $project = $request->route('project');

        if (! is_string($version) || ! $project instanceof Project) {
            return false;
        }

        return $query === Arr::query(['version' => $version])
            && $project->versions()->where('name', $version)->exists();
    }
}
