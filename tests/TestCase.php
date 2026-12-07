<?php

namespace Cyberwizard\S3Failover\Tests;

use Cyberwizard\S3Failover\S3FailoverServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            S3FailoverServiceProvider::class,
        ];
    }
}
