<?php

namespace App\Harvest\Enums;

/**
 * How a source publishes its catalogue (brief F5 `access_type`): an API, an OPDS feed, a bulk dump such as Gutenberg's catalogue file, or an
 * official mirror. A source that offers none of these is never harvested (brief F3: no crawling).
 */
enum SourceAccess: string
{
    case Api = 'api';
    case Opds = 'opds';
    case BulkDump = 'bulk_dump';
    case Mirror = 'mirror';
}
