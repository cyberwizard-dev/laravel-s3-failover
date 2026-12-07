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

Schedule the backlog drain command in `routes/console.php`:

```php
Schedule::command('storage:sync-failover')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();
```

## Docker and persistent volumes

When running in Docker (or with separate web, queue worker, and scheduler
containers), mount a **shared persistent volume** at the fallback disk root
(`storage/app/s3-failover`) on every container that writes, serves, or syncs
files:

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
