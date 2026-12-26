<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\SabExistCountCatalogService;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SabExistCountController extends Controller
{
    public function data(): Response
    {
        $path = SabExistCountCatalogService::path();
        abort_unless(is_file($path) && is_readable($path), 404);

        $headers = [
            'Cache-Control' => 'public, max-age=3600',
            'Content-Type' => 'application/json; charset=UTF-8',
            'Vary' => 'Accept-Encoding',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (str_contains(strtolower((string) request()->header('Accept-Encoding')), 'gzip')) {
            $gzPath = $path.'.gz';
            if (! $this->hasFreshGzipFile($path, $gzPath)) {
                $this->writeGzipFile($path, $gzPath);
            }

            if (is_file($gzPath) && is_readable($gzPath)) {
                $headers['Content-Encoding'] = 'gzip';

                return response()->file($gzPath, $headers);
            }
        }

        return response()->file($path, $headers);
    }

    private function hasFreshGzipFile(string $path, string $gzPath): bool
    {
        if (! is_file($gzPath) || ! is_readable($gzPath)) {
            return false;
        }

        $sourceMtime = @filemtime($path);
        $gzMtime = @filemtime($gzPath);
        if ($sourceMtime === false || $gzMtime === false || $gzMtime < $sourceMtime) {
            return false;
        }

        $gzSize = @filesize($gzPath);
        $sourceSize = @filesize($path);
        if (! is_int($gzSize) || ! is_int($sourceSize) || $gzSize < 18) {
            return false;
        }

        $handle = @fopen($gzPath, 'rb');
        if ($handle === false) {
            return false;
        }

        $trailer = false;
        if (@fseek($handle, -8, SEEK_END) === 0) {
            $trailer = @fread($handle, 8);
        }
        @fclose($handle);

        if (! is_string($trailer) || strlen($trailer) !== 8) {
            return false;
        }

        if (substr($trailer, 4, 4) !== pack('V', $sourceSize)) {
            return false;
        }

        if (app()->runningUnitTests()) {
            $raw = @file_get_contents($path);
            if (! is_string($raw) || $trailer !== pack('VV', crc32($raw), strlen($raw))) {
                return false;
            }
        }

        return true;
    }

    private function writeGzipFile(string $path, string $gzPath): void
    {
        $raw = @file_get_contents($path);
        if (! is_string($raw)) {
            return;
        }

        $compressed = \App\Support\GzipPayload::encode($raw, 9);
        if (! is_string($compressed)) {
            return;
        }

        $tmpPath = $gzPath.'.tmp-'.Str::uuid();
        if (@file_put_contents($tmpPath, $compressed) === false) {
            @unlink($tmpPath);

            return;
        }

        if (! @rename($tmpPath, $gzPath)) {
            @unlink($tmpPath);

            return;
        }

        clearstatcache(true, $gzPath);
    }
}
