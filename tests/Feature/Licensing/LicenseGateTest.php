<?php

use App\Catalog\Ingestion\Deduplicator;
use App\Library\ReadingPlace;
use App\Licensing\LicenseGate;
use App\Models\ContentLicense;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Reader\ContentAccessGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A reader who saved `$country` in Settings, or nothing.
 */
function readerIn(?string $country): User
{
    $user = User::factory()->create();
    $user->profile()->updateOrCreate([], ['country' => $country]);

    return $user->fresh();
}

beforeEach(function () {
    Storage::fake(ContentSource::disk());
    $this->gate = app(LicenseGate::class);
});

test('a licensed file with no licence record behaves as before for a reader', function () {
    $source = ContentSource::factory()->licensed()->verified()->ready()->create();

    expect($this->gate->allows($source, readerIn(null)))->toBeTrue();
});

test('a file that is not licensed is none of its business, whatever licence covers the story', function () {
    [, $media] = licensedSource(['ends_on' => today()->subDay()]);

    expect($this->gate->allows(ContentSource::factory()->for($media)->publicDomain()->verified()->ready()->create(), readerIn(null)))->toBeTrue()
        ->and($this->gate->allows(ContentSource::factory()->for($media)->publicDomain()->verified()->ready()->create(), null))->toBeTrue();
});

test('an active worldwide licence allows any reader, including one with no country', function () {
    [$source] = licensedSource(['worldwide' => true]);

    expect($this->gate->allows($source, readerIn(null)))->toBeTrue()->and($this->gate->allows($source, readerIn('US')))->toBeTrue();
});

test('a licence counts from its first day to the end of its last, and only once approved', function () {
    [$source, $media] = licensedSource(['starts_on' => today()->addDay(), 'ends_on' => today()->addDays(2)]);
    $user = readerIn(null);

    expect($this->gate->allows($source->fresh(), $user))->toBeFalse();
    $this->travelTo(today()->addDay()->startOfDay());
    expect($this->gate->allows($source->fresh(), $user))->toBeTrue();
    $this->travelTo(today()->addDay()->endOfDay());
    expect($this->gate->allows($source->fresh(), $user))->toBeTrue();
    $this->travelTo(today()->addDay()->startOfDay());
    expect($this->gate->allows($source->fresh(), $user))->toBeFalse();

    licenseFor($media, ['approved_at' => null, 'approved_by' => null, 'starts_on' => today(), 'ends_on' => today()->addYear()]);
    expect($this->gate->allows($source->fresh(), $user))->toBeFalse();
});

test('a territory licence allows a reader in the list and blocks outside it and with no country', function () {
    [$source] = licensedSource(['worldwide' => false, 'territories' => ['JP', 'KR']]);

    expect($this->gate->allows($source, readerIn('KR')))->toBeTrue()
        ->and($this->gate->allows($source, readerIn('US')))->toBeFalse()
        ->and($this->gate->allows($source, readerIn(null)))->toBeFalse();
});

test('two licences: one lapsed and one active in the reader\'s country allows; none matching blocks', function () {
    [$source, $media] = licensedSource(['worldwide' => false, 'territories' => ['US'], 'ends_on' => today()->subDay()]);
    licenseFor($media, ['worldwide' => false, 'territories' => ['JP']]);

    expect($this->gate->allows($source, readerIn('JP')))->toBeTrue()->and($this->gate->allows($source, readerIn('US')))->toBeFalse();
});

test('a guest gets an active worldwide licence and nothing less (D2-25)', function (?array $license, bool $allowed) {
    [$source, $media] = licensedSource($license ?? []);

    if ($license === null) {
        $media->licenses()->detach();
    }

    expect($this->gate->allows($source->fresh(), null))->toBe($allowed)
        ->and((new ContentAccessGate)->allows(null, $source->fresh()))->toBe($allowed);
})->with([
    'worldwide' => [['worldwide' => true], true],
    'some countries' => [['worldwide' => false, 'territories' => ['US']], false],
    'ended' => [['worldwide' => true, 'ends_on' => '2020-01-01'], false],
    'no licence on record' => [null, false],
]);

test('merging a duplicate keeps its story licensed', function () {
    [$source, $media] = licensedSource(['worldwide' => false, 'territories' => ['JP']]);
    $kept = Media::factory()->create();
    $shared = $media->licenses()->first();
    $kept->licenses()->attach($shared); // on both already: no clash
    $only = licenseFor($media, ['ends_on' => today()->subDay()]);

    app(Deduplicator::class)->merge($kept, $media);

    expect($kept->licenses()->pluck('content_licenses.id')->sort()->values()->all())->toBe([$shared->id, $only->id])
        ->and($this->gate->allows($source->fresh(), readerIn('US')))->toBeFalse()
        ->and(DB::table('content_license_media')->where('media_id', $media->id)->exists())->toBeFalse();
});

test('a list asks for its licences once, however many of its stories are licensed', function () {
    $stories = collect(range(1, 4))->map(fn () => licensedSource(['worldwide' => false, 'territories' => ['JP']])[1])
        ->push(ContentSource::factory()->licensed()->verified()->ready()->create()->media);
    $reader = readerIn('JP');
    $reader->profile; // read once per request, not per list

    DB::enableQueryLog();
    $labels = ReadingPlace::labels($reader, $stories->map(fn (Media $story) => $story->fresh()));

    expect($labels)->toHaveCount(5)->and(collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "content_licenses"')))->toHaveCount(1)
        ->and(ReadingPlace::labels(readerIn('US'), $stories->map(fn (Media $story) => $story->fresh())))->toHaveCount(1);
});

test('what was agreed never leaves the server with the model', function () {
    $license = ContentLicense::factory()->create(['revenue_terms' => 'secret split', 'agreement_path' => 'agreements/x.pdf']);

    expect($license->toArray())->not->toHaveKeys(['revenue_terms', 'agreement_path'])
        ->and(config('filesystems.disks.licenses.serve'))->toBeFalse()
        ->and(config('filesystems.disks.licenses'))->not->toHaveKey('url');
});
