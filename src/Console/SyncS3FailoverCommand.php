<?php

namespace Cyberwizard\S3Failover\Console;

use Aws\Exception\AwsException;
use Cyberwizard\S3Failover\Events\S3FailoverSyncDeferred;
use Cyberwizard\S3Failover\Events\S3FailoverSyncRecovered;
use Cyberwizard\S3Failover\S3Connection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;

class SyncS3FailoverCommand extends Command
{
    protected $signature = 'storage:sync-failover {--limit=200 : Maximum number of objects to push per run}';

    protected $description = 'Pushes objects staged on the local failover volume back to S3 once the bucket is reachable again.';

    public function handle(): int
    {
        $staging = Storage::disk((string) config('s3-failover.fallback', 's3-staging'));
        $paths = array_slice($staging->allFiles(), 0, max(1, (int) $this->option('limit')));

        if ($paths === []) {
            $this->info('Nothing staged for S3.');

            return self::SUCCESS;
        }

        if (S3Connection::unavailable()) {
            S3FailoverSyncDeferred::dispatch(count($paths));
            $this->warn('S3 is still marked unavailable; '.count($paths).' object(s) stay staged.');

            return self::SUCCESS;
        }

        $primary = Storage::disk((string) config('s3-failover.primary', 's3-primary'));
        $pushed = 0;
        $localFailure = false;

        foreach ($paths as $path) {
            $stream = $staging->readStream($path);

            if (! is_resource($stream)) {
                $this->error("Unable to read staged object [{$path}]; leaving it in place.");
                $localFailure = true;

                continue;
            }

            try {
                $primary->getDriver()->writeStream($path, $stream);
            } catch (FilesystemException|AwsException $e) {
                S3Connection::markUnavailable($e);
                S3FailoverSyncDeferred::dispatch(count($paths) - $pushed, $e);
                $this->warn('S3 synchronization deferred; unuploaded objects remain staged.');

                return $localFailure ? self::FAILURE : self::SUCCESS;
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            if (! $staging->delete($path)) {
                $this->error("Unable to remove synchronized staged object [{$path}].");
                $localFailure = true;

                continue;
            }

            $pushed++;
        }

        $this->info("Pushed {$pushed} staged object(s) to S3.");

        if (! $localFailure && $pushed > 0 && $staging->allFiles() === []) {
            S3FailoverSyncRecovered::dispatch($pushed);
        }

        return $localFailure ? self::FAILURE : self::SUCCESS;
    }
}
