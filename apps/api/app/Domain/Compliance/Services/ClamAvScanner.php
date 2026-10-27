<?php

namespace App\Domain\Compliance\Services;

use App\Domain\Compliance\Contracts\MalwareScanner;
use Illuminate\Support\Facades\Log;

/**
 * ClamAV-compatible scanner adapter via clamd (or a scanning service URL).
 *
 * Without a configured scanner every upload is reported as `not_scanned`, and callers
 * must treat that as "quarantined, do not serve" rather than "clean".
 */
class ClamAvScanner implements MalwareScanner
{
    public function __construct(private readonly ?string $clamdSocketOrUrl) {}

    public function scan(string $absolutePath): array
    {
        if (! $this->clamdSocketOrUrl) {
            Log::warning('upload.scanner_not_configured', ['file' => basename($absolutePath)]);

            return ['clean' => false, 'engine' => 'unconfigured', 'detail' => 'scanner_missing_file_quarantined'];
        }

        if (! is_file($absolutePath)) {
            return ['clean' => false, 'engine' => 'clamav', 'detail' => 'file_missing'];
        }

        try {
            $socket = @fsockopen($this->clamdSocketOrUrl, 0, $errno, $errstr, 5);
            if (! $socket) {
                return ['clean' => false, 'engine' => 'clamav', 'detail' => 'scanner_unreachable'];
            }

            fwrite($socket, "zINSTREAM\0");
            $handle = fopen($absolutePath, 'rb');

            while (! feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }

            fclose($handle);
            fwrite($socket, pack('N', 0));
            $response = trim((string) fgets($socket, 4096));
            fclose($socket);

            return [
                'clean' => str_contains($response, 'OK'),
                'engine' => 'clamav',
                'detail' => $response,
            ];
        } catch (\Throwable $e) {
            Log::error('upload.scan_failed', ['error' => $e->getMessage()]);

            return ['clean' => false, 'engine' => 'clamav', 'detail' => 'scan_error'];
        }
    }
}