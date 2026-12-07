<?php

namespace Cyberwizard\S3Failover;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use League\Flysystem\FilesystemAdapter as FlysystemAdapter;
use League\Flysystem\FilesystemOperator;
use Psr\Http\Message\StreamInterface;
use Throwable;

class FailoverFilesystemAdapter extends AwsS3V3Adapter
{
    public function __construct(
        FilesystemOperator $driver,
        FlysystemAdapter $adapter,
        array $config,
        S3Client $client,
        protected FilesystemAdapter $fallback,
    ) {
        parent::__construct($driver, $adapter, $config, $client);
    }

    public function temporaryUrl($path, $expiration, array $options = [])
    {
        if ($this->fallback->fileExists($path)) {
            return URL::temporarySignedRoute($this->downloadRouteName(), $expiration, ['path' => $path]);
        }

        return parent::temporaryUrl($path, $expiration, $options);
    }

    public function url($path)
    {
        if ($this->fallback->fileExists($path)) {
            return URL::signedRoute($this->downloadRouteName(), ['path' => $path]);
        }

        return parent::url($path);
    }

    public function put($path, $contents, $options = [])
    {
        $options = is_string($options) ? ['visibility' => $options] : (array) $options;

        if ($contents instanceof File || $contents instanceof UploadedFile) {
            return $this->putFile($path, $contents, $options);
        }

        if ($contents instanceof StreamInterface) {
            $contents = (string) $contents;
        }

        if (! $this->shouldUseFallback()) {
            try {
                $this->write($path, $contents, $options);

                return true;
            } catch (Throwable $e) {
                $this->failOver($e);
            }
        }

        return $this->fallback->put($path, $this->rewound($contents), $options);
    }

    public function writeStream($path, $resource, array $options = [])
    {
        if (! $this->shouldUseFallback()) {
            try {
                $this->driver->writeStream($path, $resource, $options);

                return true;
            } catch (Throwable $e) {
                $this->failOver($e);
            }
        }

        return $this->fallback->writeStream($path, $this->rewound($resource), $options);
    }

    public function exists($path)
    {
        if ($this->shouldUseFallback()) {
            return $this->fallback->exists($path);
        }

        try {
            if ($this->driver->has($path)) {
                return true;
            }
        } catch (Throwable $e) {
            $this->failOver($e);

            return $this->fallback->exists($path);
        }

        return $this->fallback->exists($path);
    }

    public function get($path)
    {
        if ($this->shouldUseFallback()) {
            return $this->fallback->get($path);
        }

        try {
            return $this->driver->read($path);
        } catch (Throwable $e) {
            $this->failOverUnlessMissing($e);
        }

        return $this->fallback->get($path);
    }

    public function readStream($path)
    {
        if ($this->shouldUseFallback()) {
            return $this->fallback->readStream($path);
        }

        try {
            return $this->driver->readStream($path);
        } catch (Throwable $e) {
            $this->failOverUnlessMissing($e);
        }

        return $this->fallback->readStream($path);
    }

    public function size($path)
    {
        if ($this->shouldUseFallback()) {
            return $this->fallback->size($path);
        }

        try {
            return $this->driver->fileSize($path);
        } catch (Throwable $e) {
            $this->failOverUnlessMissing($e);
        }

        return $this->fallback->size($path);
    }

    public function delete($paths)
    {
        $deleted = false;

        if (! $this->shouldUseFallback()) {
            try {
                $deleted = parent::delete($paths);
            } catch (Throwable $e) {
                $this->failOver($e);
            }
        }

        $this->fallback->delete($paths);

        return $deleted;
    }

    protected function shouldUseFallback(): bool
    {
        return S3Connection::unavailable();
    }

    protected function failOver(Throwable $e): void
    {
        S3Connection::markUnavailable($e);
    }

    protected function failOverUnlessMissing(Throwable $e): void
    {
        $previous = $e->getPrevious();

        if ($previous instanceof AwsException && $previous->getStatusCode() === 404) {
            return;
        }

        $this->failOver($e);
    }

    private function downloadRouteName(): string
    {
        return (string) config('s3-failover.route.name', 'storage.failover.download');
    }

    private function write(string $path, mixed $contents, array $options): void
    {
        if ($contents instanceof StreamInterface) {
            $this->driver->writeStream($path, $contents->detach(), $options);

            return;
        }

        if (is_resource($contents)) {
            $this->driver->writeStream($path, $contents, $options);

            return;
        }

        $this->driver->write($path, $contents, $options);
    }

    private function rewound(mixed $contents): mixed
    {
        if (! is_resource($contents)) {
            return $contents;
        }

        $meta = stream_get_meta_data($contents);

        if ($meta['seekable']) {
            rewind($contents);
        }

        return $contents;
    }
}
