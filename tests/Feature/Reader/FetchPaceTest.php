<?php

use App\Reader\FetchPace;

/*
 * Requests to one provider host wait for each other, so a bulk download keeps to the provider's pace; other hosts are not held up.
 */

test('a second request to the same host waits out the pace, and another host does not wait', function () {
    config()->set('bookflix.reader.fetch.pace_seconds', 0.3);

    FetchPace::wait('gutenberg.pglaf.org');

    $start = microtime(true);
    FetchPace::wait('standardebooks.org');
    expect(microtime(true) - $start)->toBeLessThan(0.1);

    $start = microtime(true);
    FetchPace::wait('gutenberg.pglaf.org');
    expect(microtime(true) - $start)->toBeGreaterThan(0.25);
});
