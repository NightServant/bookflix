<?php

namespace App\Harvest\Scanning;

/**
 * What a scan found. `NotScanned` is an honest answer, never taken for clean: a file that was not scanned is labelled so, and is never published
 * without an admin.
 */
enum ScanResult: string
{
    case Clean = 'clean';
    case Infected = 'infected';
    case NotScanned = 'not_scanned';
}
