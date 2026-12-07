<?php

namespace Cyberwizard\S3Failover\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Throwable;

class S3FailoverActivated
{
    use Dispatchable;

    public function __construct(public Throwable $exception) {}
}
