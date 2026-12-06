<?php

namespace App\Harvest\Enums;

/**
 * The licence gate's verdict on a rights statement. Only `allowed` downloads; `review` waits for an admin; `blocked` is for a statement the source's
 * policy explicitly refuses. Nothing is allowed by default.
 */
enum LicenseVerdict: string
{
    case Allowed = 'allowed';
    case Review = 'review';
    case Blocked = 'blocked';
}
