<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Build Directory Prefix
    |--------------------------------------------------------------------------
    |
    | The prefix used when naming timestamped build directories. Each
    | `npm run build` will output assets to `public/{prefix}-{timestamp}/`.
    |
    | This must match the `buildDirectory` option in your vite.config.js:
    |
    |   buildDirectory: `laravel-build-${buildId}`
    |
    */
    'build_prefix' => env('DYNAMIC_VITE_PREFIX', 'laravel-build'),

    /*
    |--------------------------------------------------------------------------
    | Keep Builds
    |--------------------------------------------------------------------------
    |
    | How many timestamped build directories to retain during deployment
    | cleanup. Older directories beyond this limit should be removed by
    | your deploy script so the web root does not accumulate stale assets.
    |
    | Used informatively — the cleanup itself runs in your deploy script via:
    |   ls -t laravel-build-* | tail -n +{keep_builds+1} | xargs -r rm -rf
    |
    */
    'keep_builds' => env('DYNAMIC_VITE_KEEP_BUILDS', 3),

];
