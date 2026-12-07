<?php

namespace Cyberwizard\S3Failover\Tests;

use Aws\S3\S3Client;
use Cyberwizard\S3Failover\Events\S3FailoverSyncDeferred;
use Cyberwizard\S3Failover\Events\S3FailoverSyncRecovered;
use Cyberwizard\S3Failover\FailoverFilesystemAdapter;
use Cyberwizard\S3Failover\S3Connection;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter as FlysystemAdapter;
use League\Flysystem\UnableToWriteFile;
use Mockery;

class S3FailoverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        S3Connection::reset();
        Storage::fake('s3-staging');
        Storage::fake('s3-primary');
    }

    public function test_writes_fall_back_to_staging_and_generate_signed_download_urls(): void
    {
        $adapter = Mockery::mock(FlysystemAdapter::class);
        $adapter->shouldReceive('write')->andThrow(UnableToWriteFile::atLocation('faces/a.jpg', 'S3 down'));

        $failover = $this->makeFailover($adapter);

        $this->assertTrue($failover->put('faces/a.jpg', 'image-bytes'));
        $this->assertTrue(S3Connection::unavailable());
        $this->assertSame('image-bytes', Storage::disk('s3-staging')->get('faces/a.jpg'));

        $url = $failover->url('faces/a.jpg');
        $this->assertStringContainsString('/storage/failover/download', $url);

        $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('storage.failover.download', ['path' => 'faces/a.jpg']))
            ->assertForbidden();
    }

    public function test_sync_command_drains_staged_files_and_dispatches_recovered_event(): void
    {
        Event::fake();

        Storage::disk('s3-staging')->put('faces/one.jpg', 'one');
        Storage::disk('s3-staging')->put('faces/two.jpg', 'two');

        $this->artisan('storage:sync-failover', ['--limit' => 1])->assertSuccessful();
        $this->assertCount(1, Storage::disk('s3-staging')->allFiles());
        Event::assertNotDispatched(S3FailoverSyncRecovered::class);

        $this->artisan('storage:sync-failover', ['--limit' => 5])->assertSuccessful();
        $this->assertSame([], Storage::disk('s3-staging')->allFiles());
        $this->assertSame('one', Storage::disk('s3-primary')->get('faces/one.jpg'));
        $this->assertSame('two', Storage::disk('s3-primary')->get('faces/two.jpg'));
        Event::assertDispatched(S3FailoverSyncRecovered::class, fn (S3FailoverSyncRecovered $e) => $e->pushedCount === 1);
    }

    public function test_sync_command_defers_when_s3_is_marked_unavailable(): void
    {
        Event::fake();

        Storage::disk('s3-staging')->put('faces/pending.jpg', 'pending');
        S3Connection::markUnavailable(new \RuntimeException('Down'));

        $this->artisan('storage:sync-failover')->assertSuccessful();

        $this->assertTrue(Storage::disk('s3-staging')->exists('faces/pending.jpg'));
        Event::assertDispatched(S3FailoverSyncDeferred::class, fn (S3FailoverSyncDeferred $e) => $e->stagedCount === 1);
    }

    public function test_package_automatically_schedules_sync_command(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $events = collect($schedule->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'storage:sync-failover'));

        $this->assertCount(1, $events);
    }

    private function makeFailover(FlysystemAdapter $adapter): FailoverFilesystemAdapter
    {
        $client = Mockery::mock(S3Client::class);

        return new FailoverFilesystemAdapter(
            new Filesystem($adapter),
            $adapter,
            ['bucket' => 'test-bucket'],
            $client,
            Storage::disk('s3-staging'),
        );
    }
}
