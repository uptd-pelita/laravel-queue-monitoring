<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AssetController extends Controller
{
    public function __invoke(string $file): BinaryFileResponse
    {
        $path = __DIR__.'/../../../resources/assets/'.$file;

        abort_unless(in_array($file, ['queue-monitor.css', 'queue-monitor.js'], true) && is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => str_ends_with($file, '.css') ? 'text/css; charset=UTF-8' : 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
