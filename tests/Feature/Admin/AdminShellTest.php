<?php

use App\Enums\DuplicateStatus;
use App\Models\DuplicateCandidate;
use App\Models\Media;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/*
 * The admin shell (A6): the account at the top of the sidebar, five destinations from `config('bookflix.admin_navigation')`, the group's pages as
 * link tabs above each page, on every page an admin can open, and nothing of the reader shell.
 */

beforeEach(function () {
    Cache::forget('admin.dashboard-counts');
    Http::fake(['*/health' => Http::response(['status' => 'ok'])]);
});

dataset('admin shell pages', [
    'admin.index' => ['admin.index', fn () => [], 'Overview', [], null],
    'admin.providers' => ['admin.providers', fn () => [], 'Operations', ['Sync', 'Models'], 'Sync'],
    'admin.media.index' => ['admin.media.index', fn () => [], 'Catalog', ['Media', 'Reading files', 'Staff picks', 'Applications', 'Licences'], 'Media'],
    'admin.media.edit' => ['admin.media.edit', fn () => ['media' => Media::factory()->create()], 'Catalog', ['Media', 'Reading files', 'Staff picks', 'Applications', 'Licences'], 'Media'],
    'admin.duplicates' => ['admin.duplicates', fn () => [], 'Review', ['Duplicates', 'Classification'], 'Duplicates'],
    'admin.classifications' => ['admin.classifications', fn () => [], 'Review', ['Duplicates', 'Classification'], 'Classification'],
    'admin.staff-picks' => ['admin.staff-picks', fn () => [], 'Catalog', ['Media', 'Reading files', 'Staff picks', 'Applications', 'Licences'], 'Staff picks'],
    'admin.content' => ['admin.content', fn () => [], 'Catalog', ['Media', 'Reading files', 'Staff picks', 'Applications', 'Licences'], 'Reading files'],
    'admin.applications' => ['admin.applications', fn () => [], 'Catalog', ['Media', 'Reading files', 'Staff picks', 'Applications', 'Licences'], 'Applications'],
    'admin.licenses' => ['admin.licenses', fn () => [], 'Catalog', ['Media', 'Reading files', 'Staff picks', 'Applications', 'Licences'], 'Licences'],
    'admin.models' => ['admin.models', fn () => [], 'Operations', ['Sync', 'Models'], 'Models'],
    'admin.models.compare' => ['admin.models.compare', fn () => [], 'Operations', ['Sync', 'Models'], 'Models'],
    'admin.users' => ['admin.users', fn () => [], 'People', ['Users', 'Reports'], 'Users'],
    'admin.moderation' => ['admin.moderation', fn () => [], 'People', ['Users', 'Reports'], 'Reports'],
]);

test('the sidebar has five destinations and every page in a group shows its link tabs', function (string $name, Closure $parameters, string $group, array $tabs, ?string $currentTab) {
    $html = $this->actingAs(User::factory()->admin()->create())->get(route($name, $parameters()))->assertOk()->getContent();
    $items = adminNav($html);

    expect(array_column($items, 'label'))->toBe(['Overview', 'Catalog', 'Review', 'Operations', 'People'])
        ->and(array_column($items, 'href'))->toBe([route('admin.index'), route('admin.media.index'), route('admin.duplicates'), route('admin.providers'), route('admin.users')])
        ->and(collect($items)->where('current', true)->pluck('label')->all())->toBe([$group])
        ->and(array_column(adminTabs($html), 'label'))->toBe($tabs)
        ->and(collect(adminTabs($html))->where('current', true)->pluck('label')->all())->toBe($currentTab === null ? [] : [$currentTab]);
})->with('admin shell pages');

test('every tab links to the page\'s own URL, so old bookmarks keep working (D2-9)', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.content'))->assertOk()->getContent();

    expect(array_column(adminTabs($html), 'href'))->toBe([route('admin.media.index'), route('admin.content'), route('admin.staff-picks'), route('admin.applications'), route('admin.licenses')]);

    foreach (['/admin/providers', '/admin/media', '/admin/duplicates', '/admin/classifications', '/admin/staff-picks', '/admin/content', '/admin/models', '/admin/users', '/admin/reports'] as $path) {
        $this->get($path)->assertOk();
    }
});

test('Review shows the sum of waiting duplicates and classes, each tab its own count, People the open reports', function () {
    DuplicateCandidate::factory()->count(3)->create();
    DuplicateCandidate::factory()->create(['status' => DuplicateStatus::Dismissed]);
    $this->seed(DeweySeeder::class);
    classified(Media::factory()->count(2)->create(), '813', status: 'pending');

    $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.duplicates'))->getContent();
    $items = collect(adminNav($html))->keyBy('label');
    $tabs = htmlQuery($html, '//nav[@aria-label="Section pages"]/a/span');

    expect($items['Review']['count'])->toBe('5')
        ->and($items['Catalog']['count'])->toBeNull()
        ->and($items['People']['count'])->toBeNull()
        ->and($tabs->length)->toBe(2)
        ->and(trim($tabs->item(0)->textContent))->toBe('3')
        ->and(trim($tabs->item(1)->textContent))->toBe('2');
});

test('the account block is at the top of the sidebar, centred: large avatar, name, Settings and Sign out, and nothing at the bottom', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);

    $html = $this->actingAs($admin)->get(route('admin.index'))->assertOk()->getContent();

    expect(substr_count($html, 'data-test="admin-account"'))->toBe(1)
        ->and(strpos($html, 'data-test="admin-account"'))->toBeLessThan(strpos($html, 'aria-label="Admin sections"'))
        ->and(htmlQuery($html, '//*[@data-test="admin-account"]//*[@data-flux-avatar][@data-size="xl"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="admin-account"][contains(@class,"items-center")][contains(@class,"text-center")]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@data-test="admin-account"]//div[contains(@class,"justify-center")]//a[@data-test="admin-settings-link"]')->length)->toBe(1)
        ->and($html)->toContain('Ada Admin')->toContain('href="'.route('admin.settings').'"')->toContain('action="'.route('logout').'"')
        ->and($html)->not->toContain('href="'.route('settings.edit').'"');
});

test('the admin pages carry none of the reader shell', function () {
    $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))->assertOk()->getContent();

    expect(primaryNavs($html))->toBe(['header' => '', 'bottom' => ''])
        ->and($html)->not->toContain('data-palette-panel')
        ->and($html)->toContain('Skip to content')
        ->and(substr_count($html, '<h1'))->toBe(1);
});

test('the sidebar counts are kept for a minute', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('admin.users'))->assertOk();

    expect(Cache::has('admin.dashboard-counts'))->toBeTrue();
});

test('an admin sees the admin shell on the admin settings page, a reader the reader shell on theirs', function () {
    $this->actingAs(User::factory()->admin()->create());

    $html = $this->get(route('admin.settings'))->assertOk()->getContent();

    expect(adminNav($html))->toHaveCount(5)
        ->and(collect(adminNav($html))->where('current', true)->all())->toBe([])
        ->and(htmlQuery($html, '//*[@data-test="admin-settings-link"][@aria-current="page"]')->length)->toBe(1)
        ->and($html)->not->toContain('href="#reading"')
        ->and($html)->not->toContain('href="#privacy"')
        ->and($html)->toContain('href="#security"')
        ->and(primaryNavs($html)['header'])->toBe('');

    $this->actingAs(User::factory()->create());

    $html = $this->get(route('settings.edit'))->assertOk()->getContent();

    expect(adminNav($html))->toBe([])
        ->and(primaryNavs($html)['header'])->not->toBe('')
        ->and($html)->toContain('href="#reading"');
});

test('reader pages never render the admin navigation', function () {
    $this->actingAs(User::factory()->create());

    foreach (['home', 'discover', 'library.index'] as $name) {
        expect(adminNav($this->get(route($name))->assertOk()->getContent()))->toBe([]);
    }
});

test('the top-level admin pages have no way back, and the media edit page links up to Media', function () {
    $this->actingAs(User::factory()->admin()->create());

    expect($this->get(route('admin.providers'))->getContent())->not->toContain('>Admin</flux:button')
        ->and(htmlQuery($this->get(route('admin.users'))->getContent(), '//main//a[@href="'.route('admin.index').'"]')->length)->toBe(0);

    $media = Media::factory()->create();
    $this->get(route('admin.media.edit', $media))->assertSee('href="'.route('admin.media.index').'"', false);
});
