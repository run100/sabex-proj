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
     * @param  list<string>  $args
     */
    private static function runGzipBinary(array $args, string $input): ?string
    {
        if (! \function_exists('proc_open')) {
            return null;
        }

        foreach (['/usr/bin/gzip', '/bin/gzip'] as $bin) {
            if (! @\is_executable($bin)) {
                continue;
            }

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = @\proc_open(\array_merge([$bin], $args), $descriptors, $pipes);
            if (! \is_resource($proc)) {
                continue;
            }

            $written = 0;
            $len = \strlen($input);
            while ($written < $len) {
                $chunk = @\fwrite($pipes[0], \substr($input, $written, 65536));
                if (! \is_int($chunk) || $chunk <= 0) {
                    break;
                }
                $written += $chunk;
            }
            @\fclose($pipes[0]);

            $output = @\stream_get_contents($pipes[1]);
            @\fclose($pipes[1]);
            @\fclose($pipes[2]);
            $code = @\proc_close($proc);

            if ($code === 0 && \is_string($output) && $output !== '') {
                return $output;
            }
        }

        return null;
    }
}
