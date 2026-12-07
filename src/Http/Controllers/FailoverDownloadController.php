<?php

namespace Cyberwizard\S3Failover\Http\Controllers;

use Cyberwizard\S3Failover\S3Connection;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FailoverDownloadController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $path = $request->query('path');
        abort_unless(
            is_string($path)
                && $path !== ''
                && ! str_contains($path, '\\')
                && ! str_starts_with($path, '/')
                && ! preg_match('~(?:^|/)\.\.?(?:/|$)|[\x00-\x1f\x7f]~', $path),
            404,
        );

        $staging = Storage::disk((string) config('s3-failover.fallback', 's3-staging'));
        $stream = $staging->fileExists($path) ? $staging->readStream($path) : null;

        if (! is_resource($stream)) {
            abort_if(S3Connection::unavailable(), 503);
            $stream = Storage::disk((string) config('s3-failover.disk', 's3'))->readStream($path);
        }

        abort_unless(is_resource($stream), S3Connection::unavailable() ? 503 : 404);

        $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'csv' => 'text/csv',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            default => 'application/octet-stream',
        };
        $inline = in_array($type, ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp'], true);

        $response = response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $response->headers->set('Content-Disposition', $response->headers->makeDisposition($inline ? 'inline' : 'attachment', basename($path), 'download'));

        return $response;
    }
}
