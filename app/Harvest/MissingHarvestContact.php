<?php

namespace App\Harvest;

use RuntimeException;

/**
 * HARVEST_CONTACT_EMAIL is not set (or is not an address), so the harvester cannot say who it is. No run starts without it, and it is not
 * counted against the source: the source did nothing wrong.
 */
class MissingHarvestContact extends RuntimeException {}
