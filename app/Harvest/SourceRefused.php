<?php

namespace App\Harvest;

use RuntimeException;

/**
 * A harvest source that may not be stored, enabled or run: it is on the brief's F4 exclusion list, or it lacks the owner's approval.
 */
class SourceRefused extends RuntimeException {}
