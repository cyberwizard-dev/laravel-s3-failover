<?php

namespace Cyberwizard\S3Failover;

use Cyberwizard\S3Failover\Events\S3FailoverActivated;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class S3Connection
{
    public static function exists(string $path, ?string $disk = null): bool
    {
        if ($path === '' || self::unavailable()) {
            return false;
        }

        try {
            return Storage::disk($disk ?? (string) config('s3-failover.disk', 's3'))->exists($path);
        } catch (Throwable $e) {
            self::markUnavailable($e);

            return false;
        }
    }

    public static function unavailable(): bool
    {
        return (bool) Cache::get(self::cacheKey(), false);
    }

    public static function markUnavailable(Throwable $e): void
    {
        if (self::unavailable()) {
            return;
        }

        Cache::put(self::cacheKey(), true, now()->addSeconds(self::cooldownSeconds()));

        Log::warning('S3 bucket is unreachable; skipping object checks for the next few minutes.', [
            'exception' => $e->getMessage(),
            'cause' => $e->getPrevious()?->getMessage(),
        ]);

        S3FailoverActivated::dispatch($e);
    }

    public static function reset(): void
    {
        Cache::forget(self::cacheKey());
    }

    private static function cacheKey(): string
    {
        return (string) config('s3-failover.cache_key', 's3:unavailable');
    }

    private static function cooldownSeconds(): int
    {
        return max(1, (int) config('s3-failover.cooldown_seconds', 300));
    }
}
