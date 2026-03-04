<?php

namespace Eugendev\LaravelDynamicVite\Console;

use Eugendev\LaravelDynamicVite\DynamicVite;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'dynamic-vite:install
                            {--force : Overwrite already-published config files}';

    protected $description = 'Install Laravel Dynamic Vite: publish config and patch vite.config.js';

    public function handle(): int
    {
        $this->components->info('Installing Laravel Dynamic Vite...');

        // 1. Publish config
        $this->components->task('Publishing config', function () {
            $this->callSilently('vendor:publish', [
                '--tag'   => 'dynamic-vite-config',
                '--force' => $this->option('force'),
            ]);
        });

        // 2. Patch vite.config.js
        $patched = false;
        $this->components->task('Patching vite.config.js', function () use (&$patched) {
            $patched = $this->patchViteConfig();
            return $patched;
        });

        // 3. Warn if AppServiceProvider still has manual DynamicVite code
        $this->checkServiceProvider();

        $this->newLine();
        $this->components->info('Laravel Dynamic Vite installed successfully!');
        $this->newLine();
        $this->line('  <fg=gray>What was done:</>');
        $this->line('  ✓ Config published to  <fg=cyan>config/dynamic-vite.php</>');

        if ($patched) {
            $this->line('  ✓ <fg=cyan>const buildId = Date.now();</> added to <fg=cyan>vite.config.js</>');
        }

        $this->newLine();
        $this->line('  <fg=gray>Remaining steps:</>');
        $this->line('  1. In <fg=cyan>vite.config.js</>, add to the <fg=yellow>laravel()</> plugin options:');
        $this->line('       <fg=yellow>buildDirectory: `laravel-build-${buildId}`,</>');
        $this->newLine();
        $this->line('  2. Run <fg=cyan>npm run build</> to generate your first timestamped build directory.');
        $this->newLine();
        $this->line('  3. If you had manual <fg=yellow>DynamicVite</> code in <fg=cyan>AppServiceProvider.php</>,');
        $this->line('     remove it — this package registers the same override automatically.');
        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * Inject `const buildId = Date.now();` before `export default` in vite.config.js
     * if it does not already have a timestamped build directory configured.
     */
    protected function patchViteConfig(): bool
    {
        $path = base_path('vite.config.js');

        if (! file_exists($path)) {
            $this->newLine();
            $this->components->warn('vite.config.js not found — skipping auto-patch.');
            return false;
        }

        $contents = file_get_contents($path);

        // Already has a dynamic build directory — nothing to do
        if (str_contains($contents, 'laravel-build-') || str_contains($contents, 'buildId')) {
            return false; // not "failed" — just already done
        }

        // Prepend `const buildId = Date.now();` before `export default`
        $patched = str_replace(
            'export default',
            "const buildId = Date.now();\n\nexport default",
            $contents,
            $count
        );

        if ($count > 0) {
            file_put_contents($path, $patched);
            return true;
        }

        return false;
    }

    /**
     * Warn the user if AppServiceProvider still contains the manual Vite override.
     */
    protected function checkServiceProvider(): void
    {
        $path = app_path('Providers/AppServiceProvider.php');

        if (! file_exists($path)) {
            return;
        }

        if (str_contains(file_get_contents($path), 'DynamicVite')) {
            $this->newLine();
            $this->components->warn(
                'app/Providers/AppServiceProvider.php still has manual DynamicVite code.' . PHP_EOL .
                    '  This package registers the same Vite override automatically — it is safe to remove.'
            );
        }
    }
}
