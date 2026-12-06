<?php

use App\Harvest\ExcludedSources;
use App\Harvest\Models\Source;
use App\Harvest\SourceRefused;
use App\Models\User;
use Database\Seeders\HarvestSourceSeeder;
use Illuminate\Support\Facades\DB;

test('an excluded host or name cannot be added', function (string $url, string $name) {
    expect(fn () => Source::factory()->create(['base_url' => $url, 'name' => $name]))->toThrow(SourceRefused::class);
    expect(Source::query()->count())->toBe(0);
})->with([
    'shadow library' => ['https://annas-archive.org', 'Archive'],
    'subdomain' => ['https://www.libgen.is/x', 'Books'],
    'upper case and a trailing dot' => ['https://LIBGEN.IS./x', 'Books'],
    'a port and a user' => ['https://reader@z-library.sk:8443/', 'Books'],
    'directory' => ['https://theindex.moe', 'Index'],
    'tool by name' => ['https://example.org', 'Lightnovel Crawler mirror'],
    'tool by name in another case' => ['https://example.org', 'WEBTOEPUB exports'],
    'mangadex' => ['https://mangadex.org', 'Chapters'],
    'no host at all' => ['not a url', 'Books'],
]);

test('an extra file host on an excluded site is refused too', function () {
    expect(fn () => Source::factory()->create(['vetting' => ['file_hosts' => ['files.library.example', 'cdn.annas-archive.li']]]))->toThrow(SourceRefused::class);
});

test('a look-alike that only contains an excluded name in its host is not refused', function () {
    $source = Source::factory()->create(['base_url' => 'https://notlibgen.is.example.org']);

    expect($source->exists)->toBeTrue()->and(ExcludedSources::reason($source->base_url, $source->name))->toBeNull();
});

test('every F4 site the brief names is on the list', function (string $host) {
    expect(config('bookflix.harvest.excluded_hosts'))->toContain($host);
})->with(['annas-archive.org', 'libgen.is', 'sci-hub.se', 'nyaa.si', 'mangafire.to', 'toonily.com', 'wotaku.wiki', 'everythingmoe.com', 'mangadex.org']);

test('every tool the brief names is on the name list', function (string $name) {
    expect(config('bookflix.harvest.excluded_names'))->toContain($name);
})->with(['libation', 'lightnovel crawler', 'webtoepub', 'fmd2', 'suwayomi']);

test('a source that was fine and is later pointed at an excluded host is refused on update', function () {
    $source = Source::factory()->create();

    expect(fn () => $source->update(['base_url' => 'https://z-library.sk']))->toThrow(SourceRefused::class)
        ->and($source->fresh()->base_url)->toBe('https://library.example');
});

test('a source that is renamed into an excluded tool is refused', function () {
    $source = Source::factory()->create();

    expect(fn () => $source->update(['name' => 'Libation export']))->toThrow(SourceRefused::class);
});

test('a source cannot be enabled or run without the owner approval', function () {
    $source = Source::factory()->create();

    expect(fn () => $source->update(['enabled' => true]))->toThrow(SourceRefused::class)
        ->and($source->fresh()->canRun())->toBeFalse();

    DB::connection('harvest')->table('sources')->where('id', $source->id)->update(['enabled' => true]);

    expect($source->fresh()->canRun())->toBeFalse();
});

test('an approved and enabled source runs, and stops running once paused or when its row is pointed at an excluded host', function () {
    $source = Source::factory()->approved()->create();
    expect($source->canRun())->toBeTrue();

    $source->update(['paused_at' => now()]);
    expect($source->fresh()->canRun())->toBeFalse();

    $source->update(['paused_at' => null]);
    DB::connection('harvest')->table('sources')->where('id', $source->id)->update(['base_url' => 'https://libgen.rs']);
    expect($source->fresh()->canRun())->toBeFalse();
});

test('harvest:approve stamps an admin, then enables only on request', function () {
    $admin = User::factory()->admin()->create();
    $source = Source::factory()->create(['key' => 'demo']);

    $this->artisan('harvest:approve', ['key' => 'demo', '--admin-email' => $admin->email])->assertSuccessful();
    expect($source->fresh())->approved_by->toBe($admin->id)->approved_at->not->toBeNull()->terms_checked_at->not->toBeNull()->enabled->toBeFalse();

    $this->artisan('harvest:approve', ['key' => 'demo', '--admin-email' => $admin->email, '--enable' => true])->assertSuccessful();
    expect($source->fresh()->canRun())->toBeTrue();
});

test('harvest:approve refuses a reader, a deactivated admin, an unknown key and an excluded source', function () {
    Source::factory()->create(['key' => 'demo']);
    $admin = User::factory()->admin()->create();

    $this->artisan('harvest:approve', ['key' => 'demo', '--admin-email' => User::factory()->create()->email])->assertFailed();
    $this->artisan('harvest:approve', ['key' => 'demo', '--admin-email' => User::factory()->admin()->create(['deactivated_at' => now()])->email])->assertFailed();
    $this->artisan('harvest:approve', ['key' => 'missing', '--admin-email' => $admin->email])->assertFailed();
    expect(Source::query()->where('key', 'demo')->value('approved_at'))->toBeNull();

    DB::connection('harvest')->table('sources')->insert([
        'key' => 'shadow', 'name' => 'Shadow', 'base_url' => 'https://annas-archive.org', 'adapter' => 'demo', 'access_type' => 'api',
        'license_policy' => 'us_public_domain', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('harvest:approve', ['key' => 'shadow', '--admin-email' => $admin->email, '--enable' => true])->assertFailed();
    expect(Source::query()->where('key', 'shadow')->value('approved_at'))->toBeNull();
});

test('the seeder adds Gutenberg and Standard Ebooks switched off and unapproved, with their vetting fields, and never approves on a second run', function () {
    $this->seed(HarvestSourceSeeder::class);
    $this->seed(HarvestSourceSeeder::class);

    $sources = Source::query()->orderBy('key')->get();

    expect($sources->pluck('key')->all())->toBe(['gutenberg', 'standardebooks']);

    foreach ($sources as $source) {
        expect($source)->enabled->toBeFalse()->approved_at->toBeNull()->approved_by->toBeNull()->canRun()->toBeFalse()
            ->and($source->vetting)->toHaveKeys(['official_site', 'machine_readable_licence', 'automation_allowed', 'jurisdictions', 'conditions']);
    }
});
