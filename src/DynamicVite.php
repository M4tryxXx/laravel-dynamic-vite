<?php

namespace Eugendev\LaravelDynamicVite;

class DynamicVite
{
    protected static ?array $cachedManifest = null;
    protected static ?string $cachedManifestKey = null;

    /**
     * Return the basename of the newest build directory.
     *
     * Example return: "laravel-build-1769038628215"
     *
     * Used by the Vite override to generate correct asset URLs
     * when not running the Vite dev server.
     */
    public static function latestBuildDirName(): string
    {
        $dirs = self::buildDirs();

        if (empty($dirs)) {
            // Fallback so the app doesn't crash on a fresh checkout with no builds yet
            return 'build';
        }

        return basename($dirs[0]);
    }

    /**
     * Parse and in-memory-cache the manifest.json from the newest build directory.
     *
     * The cache is invalidated automatically when the active build directory
     * changes (e.g. after a new deployment copies a new laravel-build-* dir).
     *
     * @return array<string, mixed>
     */
    public static function manifest(): array
    {
        $dirs = self::buildDirs();

        if (empty($dirs)) {
            return [];
        }

        $latest = $dirs[0];

        if (static::$cachedManifestKey !== $latest) {
            static::$cachedManifestKey = $latest;

            $file = $latest . '/manifest.json';

            static::$cachedManifest = file_exists($file)
                ? (json_decode(file_get_contents($file), true) ?? [])
                : [];
        }

        return static::$cachedManifest ?? [];
    }

    /**
     * Flush the in-memory cache. Useful in tests or when you want a forced re-read.
     */
    public static function flush(): void
    {
        static::$cachedManifest    = null;
        static::$cachedManifestKey = null;
    }

    /**
     * Return all matching build directories sorted newest-first (by filemtime).
     *
     * @return string[]
     */
    protected static function buildDirs(): array
    {
        $prefix = config('dynamic-vite.build_prefix', 'laravel-build');
        $dirs   = glob(public_path("{$prefix}-*"), GLOB_ONLYDIR) ?: [];

        usort($dirs, fn($a, $b) => filemtime($b) <=> filemtime($a));

        return $dirs;
    }
}
