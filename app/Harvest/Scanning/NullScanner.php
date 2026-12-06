<?php

namespace App\Harvest\Scanning;

use App\Harvest\Contracts\FileScanner;

/**
 * Scans nothing. Bound until the owner approves a real scanner (D2-12); every file it passes stays `not_scanned`.
 */
final class NullScanner implements FileScanner
{
    public function scan(string $path): ScanResult
    {
        return ScanResult::NotScanned;
    }
}
