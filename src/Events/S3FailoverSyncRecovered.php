<?php

namespace Cyberwizard\S3Failover\Events;

use Illuminate\Foundation\Events\Dispatchable;

class S3FailoverSyncRecovered
{
    use Dispatchable;

    public function __construct(public int $pushedCount) {}
}
