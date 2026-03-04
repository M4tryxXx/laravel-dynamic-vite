# laravel-dynamic-vite

[![Latest Version on Packagist](https://img.shields.io/packagist/v/eugendev/laravel-dynamic-vite.svg?style=flat-square)](https://packagist.org/packages/eugendev/laravel-dynamic-vite)
[![PHP Version](https://img.shields.io/badge/PHP-8.2+-777BB4?style=flat-square&logo=php)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-10%2B-FF2D20?style=flat-square&logo=laravel)](https://laravel.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](LICENSE)

**Zero-config PHP cache invalidation for Laravel Vite assets.**

Outputs assets to a unique `public/laravel-build-{timestamp}/` directory on every build. Laravel automatically detects the newest directory and serves fresh assets — no `opcache_reset()`, no `php artisan optimize:clear`, and no downtime.

Designed for environments where Laravel shares a web root with other applications (phpMyAdmin, cPanel apps, etc.) and a whole-directory symlink is not possible.

---

## The Problem

Standard Vite builds output to `public/build/`. PHP caches `manifest.json` via opcode cache. After a new deployment:

- The file on disk changes ✅
- PHP still serves the old cached manifest ❌ → stale CSS/JS

If you also need to co-host Laravel alongside phpMyAdmin or other apps, you cannot simply symlink the entire web root — which is the usual workaround.

## The Solution

Each `npm run build` creates a **new, uniquely named directory**:

```
public/
├── laravel-build-1769025989986/   ← old (kept for rollback)
├── laravel-build-1769026775757/   ← old
└── laravel-build-1769038628215/   ← current
```

This package extends Laravel's `Vite` class to automatically find the newest `laravel-build-*` directory, cache its `manifest.json`, and invalidate that cache if the directory changes. **Different path = PHP reads fresh manifest = users get new assets instantly.**

---

## Installation

```bash
composer require eugendev/laravel-dynamic-vite
```

Laravel's package auto-discovery registers the service provider automatically.

### 1. Run the install command

```bash
php artisan dynamic-vite:install
```

This will:

- Publish `config/dynamic-vite.php`
- Add `const buildId = Date.now();` to `vite.config.js`
- Warn you if `AppServiceProvider` still has manual `DynamicVite` code to remove

### 2. Add `buildDirectory` to `vite.config.js`

```js
import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";

const buildId = Date.now(); // ← added by install command

export default defineConfig({
    plugins: [
        laravel({
            input: ["resources/css/app.css", "resources/js/app.js"],
            refresh: true,
            buildDirectory: `laravel-build-${buildId}`, // ← add this line
        }),
    ],
});
```

### 3. Build your assets

```bash
npm run build
# → public/laravel-build-1769038628215/
#       ├── manifest.json
#       ├── assets/app-xxxxx.css
#       └── assets/app-xxxxx.js
```

That's it. The package handles everything else automatically.

---

## How it Works

### PHP Side (this package)

`DynamicViteServiceProvider` extends Laravel's `Vite` class via the service container:

```php
$this->app->extend(Vite::class, function () {
    return new class () extends Vite {
        protected function manifest(string $buildDirectory): array
        {
            return DynamicVite::manifest(); // reads newest laravel-build-* dir
        }

        public function __invoke($entrypoints, $buildDirectory = null): string
        {
            if (! $this->isRunningHot()) {
                $buildDirectory = DynamicVite::latestBuildDirName(); // → "laravel-build-1769038628215"
            }
            return parent::__invoke($entrypoints, $buildDirectory);
        }
    };
});
```

`DynamicVite::manifest()` scans `public/laravel-build-*` directories, sorts by `filemtime()`, reads the newest `manifest.json`, and caches the result in a static property. If the directory changes (new deployment), the cache key no longer matches and the manifest is re-read from disk.

### Vite Side (your project)

`const buildId = Date.now()` in `vite.config.js` gives every build a unique output directory. No other Vite config changes are needed.

### Dev Server

When running `npm run dev` (hot mode), the package detects `isRunningHot()` and falls back to standard Vite HMR — no changes to your development workflow.

---

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=dynamic-vite-config
```

```php
// config/dynamic-vite.php
return [
    // Prefix for build directories — must match vite.config.js buildDirectory
    'build_prefix' => env('DYNAMIC_VITE_PREFIX', 'laravel-build'),

    // How many build dirs to keep during deployment cleanup
    'keep_builds' => env('DYNAMIC_VITE_KEEP_BUILDS', 3),
];
```

---

## Multi-Application Web Root

This package was designed specifically for environments where the web root is shared with other applications and a full-directory symlink is not possible.

### Directory Structure

```
/var/www/
├── html/                                    ← Apache/Nginx web root
│   ├── index.php                            ← points to current release
│   ├── phpMyAdmin/                          ← co-hosted app
│   ├── build                               ← symlink → laravel-build-{timestamp}
│   ├── laravel-build-1769025989986/         ← old build
│   └── laravel-build-1769038628215/         ← current build
│
└── apps/
    ├── releases/
    │   ├── 2026-01-22-14-30-15/
    │   └── 2026-01-22-16-20-33/
    └── current → releases/2026-01-22-16-20-33/
```

### Why Not Just Symlink the Whole Web Root?

If `/var/www/html` contained only your Laravel app you could `ln -sfn /var/www/apps/current/public /var/www/html`. But when phpMyAdmin, Roundcube, or other apps live there too, that is not possible. This package solves the asset cache problem without requiring any web root restructuring.

### Deployment Symlink Update

During deployment, after copying the new build directory to the web root:

```bash
# Copy new build to shared web root
cp -r "public/laravel-build-${TIMESTAMP}" /var/www/html/

# Atomically update the symlink
ln -sfn "laravel-build-${TIMESTAMP}" /var/www/html/build

# Clean up old builds (keep 3)
cd /var/www/html
ls -t laravel-build-* | tail -n +4 | xargs -r rm -rf
```

---

## Deployment Script

Publish the generic deploy stub:

```bash
php artisan vendor:publish --tag=dynamic-vite-stubs
# → stubs/deploy.sh.stub
```

The stub handles:

- Timestamped release directories
- Automatic rollback on failure
- Composer install with lock-file auto-heal (`composer update` on mismatch)
- Asset copy from staging (to avoid running Node on production) **or** local build
- Atomic `current` symlink swap
- Public web root symlink update
- Laravel optimization
- Old release and build cleanup

Edit the `CONFIG` section at the top for your server paths, repo URL, and optional staging server.

---

## Upgrading from Manual Implementation

If you were using `App\Support\DynamicVite` directly before installing this package:

1. Install the package: `composer require eugendev/laravel-dynamic-vite`
2. Run `php artisan dynamic-vite:install`
3. Open `app/Providers/AppServiceProvider.php` and remove:
    - The `use App\Support\DynamicVite;` import
    - The `$this->app->extend(Vite::class, ...)` block in `register()`
4. Delete `app/Support/DynamicVite.php`

The package's `ServiceProvider` registers the exact same override automatically.

---

## API Reference

```php
use Eugendev\LaravelDynamicVite\DynamicVite;

// Returns the basename of the newest build directory
DynamicVite::latestBuildDirName(); // "laravel-build-1769038628215"

// Returns the parsed manifest array (cached)
DynamicVite::manifest(); // ['resources/js/app.js' => [...], ...]

// Flush the in-memory cache (useful in tests)
DynamicVite::flush();
```

---

## Testing in Your Project Locally

To use this package during development before publishing to Packagist, add a local path repository to your main project's `composer.json`:

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "./packages/eugendev/laravel-dynamic-vite"
        }
    ],
    "require": {
        "eugendev/laravel-dynamic-vite": "*"
    }
}
```

Then run `composer update eugendev/laravel-dynamic-vite`.

---

## Publishing to Packagist

1. Push the `packages/eugendev/laravel-dynamic-vite/` directory to a new GitHub repo (e.g. `M4tryxXx/laravel-dynamic-vite`)
2. Register at [packagist.org](https://packagist.org) and submit the repo URL
3. Tag a release: `git tag v1.0.0 && git push --tags`
4. Users can then install with: `composer require eugendev/laravel-dynamic-vite`

---

## Requirements

- PHP **8.2+**
- Laravel **10, 11, or 12**
- Vite + `laravel-vite-plugin`
- Linux/Unix environment with symlink support (for the deploy script)

---

## License

MIT — see [LICENSE](LICENSE)

**Author: [Eugen Ionita](https://github.com/M4tryxXx)**
