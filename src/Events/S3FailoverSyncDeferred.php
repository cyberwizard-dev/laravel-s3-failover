<?php

namespace Cyberwizard\S3Failover\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Throwable;

class S3FailoverSyncDeferred
{
    use Dispatchable;

    public function __construct(
        public int $stagedCount,
        public ?Throwable $exception = null,
    ) {}
}
