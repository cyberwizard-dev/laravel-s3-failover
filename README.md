# Laravel S3 Failover

Transparent S3-to-local storage failover for Laravel. When your S3 bucket is
unreachable, writes are staged on a local fallback disk, reads and signed URLs
serve seamlessly from the fallback disk, and a scheduled command drains staged
objects back to S3 once it recovers.

## Installation

Install the package with Composer:

```bash
composer require cyberwizard/laravel-s3-failover
```

Optionally publish the configuration file:

```bash
php artisan vendor:publish --tag=s3-failover-config
```

## Configuration

Configure your `s3`, `s3-primary`, and `s3-staging` disks in
`config/filesystems.php`:

```php
's3' => [
    ...$s3,
    'driver' => 's3-failover',
    'primary' => 's3-primary',
    'fallback' => 's3-staging',
],

's3-primary' => $s3,

's3-staging' => [
    'driver' => 'local',
    'root' => storage_path('app/s3-failover'),
    'throw' => false,
],
```

The package **automatically schedules** `storage:sync-failover` every 5 minutes
(`withoutOverlapping(10)` and `onOneServer()`). You can customize or disable
auto-scheduling in `config/s3-failover.php` (or via `S3_FAILOVER_SCHEDULE_ENABLED=false`).

## Using another remote disk as the failover

The `fallback` disk does not have to be `local`—it can be **any Laravel
filesystem disk** (Cloudflare R2, DigitalOcean Spaces, Backblaze B2, MinIO,
SFTP, or a secondary S3 bucket in another region):

```php
's3-staging' => [
    'driver' => 's3',
    'key' => env('R2_ACCESS_KEY_ID'),
    'secret' => env('R2_SECRET_ACCESS_KEY'),
    'region' => 'auto',
    'bucket' => env('R2_BUCKET'),
    'endpoint' => env('R2_ENDPOINT'),
    'use_path_style_endpoint' => true,
    'throw' => false,
],
```

Using a remote object store as `fallback` avoids needing a shared Docker volume
across containers.

## Docker and persistent volumes

When using a **local** `fallback` disk in Docker (or with separate web, queue
worker, and scheduler containers), mount a **shared persistent volume** at the
fallback disk root (`storage/app/s3-failover`) on every container that writes,
serves, or syncs files:

```yaml
services:
  app:
    volumes:
      - s3_failover:/var/www/html/storage/app/s3-failover
  worker:
    volumes:
      - s3_failover:/var/www/html/storage/app/s3-failover
  scheduler:
    volumes:
      - s3_failover:/var/www/html/storage/app/s3-failover

volumes:
  s3_failover:
```

Without a shared persistent volume, staged files written by web or queue
containers won't be visible to `storage:sync-failover` or download requests on
other containers, and will be lost on container restart or redeploy.

## Events

Listen for package events to wire up custom alerts or incident tracking:

- `Cyberwizard\S3Failover\Events\S3FailoverActivated`
- `Cyberwizard\S3Failover\Events\S3FailoverSyncDeferred`
- `Cyberwizard\S3Failover\Events\S3FailoverSyncRecovered`
