<?php

namespace App\Harvest;

use RuntimeException;

/**
 * The harvester cannot be asked at all: `HARVEST_API_URL` is not https, or no service token is set to call it with. The admin screen says the
 * harvest database could not be reached and the rest of the page carries on.
 */
final class HarvestUnreachable extends RuntimeException {}
