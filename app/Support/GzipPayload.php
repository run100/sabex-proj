<?php

namespace App\Support;

final class GzipPayload
{
    public static function encode(string $raw, int $level = 9): ?string
    {
        if (\function_exists('gzencode')) {
            $out = \gzencode($raw, $level);

            return \is_string($out) ? $out : null;
        }

        return self::runGzipBinary(['-c', '-'.\max(1, \min(9, $level))], $raw);
    }

    public static function decode(string $compressed): ?string
    {
        if (\function_exists('gzdecode')) {
            $out = @\gzdecode($compressed);

            return \is_string($out) ? $out : null;
        }

        return self::runGzipBinary(['-d', '-c'], $compressed);
    }

    /**
     * Use temporary file descriptors for stdin/stdout so large compressed payloads (>64KB)
     * never deadlock on OS pipe buffer limits.
     *
     * @param  list<string>  $args
     */
    private static function runGzipBinary(array $args, string $input): ?string
    {
        if (! \function_exists('proc_open')) {
            return null;
        }

        $tmpDir = \sys_get_temp_dir();
        $tmpIn = @\tempnam($tmpDir, 'sabgz_in_');
        $tmpOut = @\tempnam($tmpDir, 'sabgz_out_');
        if (! \is_string($tmpIn) || ! \is_string($tmpOut)) {
            if (\is_string($tmpIn)) {
                @\unlink($tmpIn);
            }
            if (\is_string($tmpOut)) {
                @\unlink($tmpOut);
            }

            return null;
        }

        try {
            if (@\file_put_contents($tmpIn, $input) === false) {
                return null;
            }

            foreach (['/usr/bin/gzip', '/bin/gzip'] as $bin) {
                if (! @\is_executable($bin)) {
                    continue;
                }

                $descriptors = [
                    0 => ['file', $tmpIn, 'rb'],
                    1 => ['file', $tmpOut, 'wb'],
                    2 => ['pipe', 'w'],
                ];
                $proc = @\proc_open(\array_merge([$bin], $args), $descriptors, $pipes);
                if (! \is_resource($proc)) {
                    continue;
                }

                if (isset($pipes[2]) && \is_resource($pipes[2])) {
                    @\fclose($pipes[2]);
                }
                $code = @\proc_close($proc);

                if ($code === 0 && \is_file($tmpOut)) {
                    $output = @\file_get_contents($tmpOut);
                    if (\is_string($output) && $output !== '') {
                        return $output;
                    }
                }
            }

            return null;
        } finally {
            @\unlink($tmpIn);
            @\unlink($tmpOut);
        }
    }
}
