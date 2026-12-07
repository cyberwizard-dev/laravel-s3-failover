<?php

namespace Cyberwizard\S3Failover\Tests;

use Cyberwizard\S3Failover\Events\S3FailoverActivated;
use Cyberwizard\S3Failover\S3Connection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class S3ConnectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        S3Connection::reset();
    }

    public function test_marks_connection_unavailable_and_dispatches_event_on_exception(): void
    {
        Event::fake();

        Storage::shouldReceive('disk')
            ->once()
            ->with('s3')
            ->andThrow(new RuntimeException('Connection refused'));

        $this->assertFalse(S3Connection::exists('photos/a.jpg'));
        $this->assertTrue(S3Connection::unavailable());

        Event::assertDispatched(S3FailoverActivated::class);

        $this->assertFalse(S3Connection::exists('photos/a.jpg'));
    }

    public function test_reset_restores_availability(): void
    {
        S3Connection::markUnavailable(new RuntimeException('Timeout'));
        $this->assertTrue(S3Connection::unavailable());

        S3Connection::reset();
        $this->assertFalse(S3Connection::unavailable());
    }
}
