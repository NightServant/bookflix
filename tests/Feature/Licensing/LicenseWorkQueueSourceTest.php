<?php

use App\Licensing\LicenseWorkQueueSource;
use App\Models\ContentLicense;

test('a licence ending in the window and an expired one not yet handled each raise one catalog item with a link to the licences', function () {
    ContentLicense::factory()->create(['ends_on' => today()->addDays(4)]);
    ContentLicense::factory()->create(['ends_on' => today()->addDays(9)]);
    ContentLicense::factory()->create(['ends_on' => today()->addDays(22)]);
    ContentLicense::factory()->expired()->create();
    ContentLicense::factory()->expired()->create(['expired_handled_at' => now()]);

    $items = collect(app(LicenseWorkQueueSource::class)->items())->keyBy('severity');

    expect($items->keys()->sort()->values()->all())->toBe(['error', 'warning'])
        ->and($items['error']->count)->toBe(1)->and($items['warning']->count)->toBe(2)
        ->and($items['warning']->oldestAt->toDateString())->toBe(today()->addDays(4)->toDateString())
        ->and($items->pluck('area')->unique()->all())->toBe(['catalog'])
        ->and($items->pluck('ctaUrl')->unique()->all())->toBe([route('admin.licenses')])
        ->and(config('bookflix.admin_work_queue_sources'))->toContain(LicenseWorkQueueSource::class);
});

test('nothing is raised while no licence needs an admin', function () {
    ContentLicense::factory()->create();

    expect(iterator_to_array(app(LicenseWorkQueueSource::class)->items()))->toBe([]);
});
