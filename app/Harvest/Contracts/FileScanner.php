<?php

namespace App\Harvest\Contracts;

use App\Harvest\Scanning\ScanResult;

/**
 * A malware scan of one downloaded file. The default is `NullScanner`, which scans nothing and says so: no scanner is approved yet (D2-12).
 */
interface FileScanner
{
    public function scan(string $path): ScanResult;
}
