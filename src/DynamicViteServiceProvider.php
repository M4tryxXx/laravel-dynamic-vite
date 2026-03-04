<?php

namespace Eugendev\LaravelDynamicVite;

use Illuminate\Foundation\Vite;
use Illuminate\Support\ServiceProvider;

class DynamicViteServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * Extends Laravel's built-in Vite class so it:
     *   1. Resolves manifest.json from the latest laravel-build-* directory
     *   2. Generates correct asset URLs pointing to that directory
     *
     * You do NOT need to modify AppServiceProvider — this is fully automatic
     * via Laravel's package auto-discovery.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/dynamic-vite.php',
            'dynamic-vite'
        );

        $this->app->extend(Vite::class, function () {
            return new class() extends Vite {
                /**
                 * Override manifest resolution to use the dynamic build directory.
                 */
                protected function manifest($buildDirectory): array
                {
                    return DynamicVite::manifest();
                }

                /**
                 * Override __invoke so asset URLs point to the correct timestamped
                 * build directory when not running the Vite dev server.
                 */
                public function __invoke($entrypoints, $buildDirectory = null)
                {
                    if (! $this->isRunningHot()) {
                        $buildDirectory = DynamicVite::latestBuildDirName();
                    }

                    return parent::__invoke($entrypoints, $buildDirectory);
                }
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            // Config
            $this->publishes([
                __DIR__ . '/../config/dynamic-vite.php' => config_path('dynamic-vite.php'),
            ], 'dynamic-vite-config');

            // Stubs
            $this->publishes([
                __DIR__ . '/../stubs/vite.config.js.stub' => base_path('stubs/vite.config.js.stub'),
                __DIR__ . '/../stubs/deploy.sh.stub'      => base_path('stubs/deploy.sh.stub'),
            ], 'dynamic-vite-stubs');

            // Artisan commands
            $this->commands([
                Console\InstallCommand::class,
            ]);
        }
    }
}
