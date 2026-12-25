<?php

declare(strict_types=1);

namespace Support\ResponseCache;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Spatie\ResponseCache\Hasher\DefaultHasher;

/**
 * Builds the cache key from the path and `version`, the only query parameter the pages read. Any
 * other parameter gets the page that's cached without it. CacheKnownUrls decides what is stored.
 */
final class KnownUrlHasher extends DefaultHasher
{
    protected function getNormalizedRequestUri(Request $request): string
    {
        return "/{$request->decodedPath()}?".Arr::query(['version' => $request->query('version')]);
    }
}
