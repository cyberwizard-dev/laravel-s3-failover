<?php

namespace Cyberwizard\S3Failover;

use Cyberwizard\S3Failover\Console\SyncS3FailoverCommand;
use Cyberwizard\S3Failover\Http\Controllers\FailoverDownloadController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;

class S3FailoverServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/s3-failover.php', 's3-failover');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/s3-failover.php' => config_path('s3-failover.php'),
        ], 's3-failover-config');

        $driver = (string) config('s3-failover.driver', 's3-failover');

        Storage::extend($driver, function ($app, array $config): FailoverFilesystemAdapter {
            $primary = Storage::disk($config['primary'] ?? config('s3-failover.primary', 's3-primary'));
            $fallback = Storage::disk($config['fallback'] ?? config('s3-failover.fallback', 's3-staging'));

            return new FailoverFilesystemAdapter(
                $primary->getDriver(),
                $primary->getAdapter(),
                $primary->getConfig(),
                $primary->getClient(),
                $fallback,
            );
        });

        if (config('s3-failover.route.enabled', true)) {
            Route::get(
                (string) config('s3-failover.route.path', '/storage/failover/download'),
                FailoverDownloadController::class,
            )
                ->middleware((array) config('s3-failover.route.middleware', ['signed']))
                ->name((string) config('s3-failover.route.name', 'storage.failover.download'));
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                SyncS3FailoverCommand::class,
            ]);
        }
    }
}
