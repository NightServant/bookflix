<?php

use App\Admin\AdminTrail;
use App\Models\Media;
use App\Models\Series;
use App\Models\User;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\Http;

/*
 * The trails on real pages (Task 6.4): a story's shelf path plus the story in its BreadcrumbList, with this request's CSP nonce; the shelf and
 * series pages' own trails; and on admin pages only a page under a tab gets one (P6-R17).
 */

/** @return list<array{nonce: string, data: array<string, mixed>}> */
function ldBlocks(string $html): array
{
    preg_match_all('#<script type="application/ld\+json" nonce="([^"]*)">(.*?)</script>#s', $html, $matches, PREG_SET_ORDER);

    return array_map(fn (array $block): array => ['nonce' => $block[1], 'data' => json_decode($block[2], true, flags: JSON_THROW_ON_ERROR)], $matches);
}

/** @return list<string> */
function ldNames(array $block): array
{
    return array_column($block['data']['itemListElement'], 'name');
}

beforeEach(function () {
    Http::fake(['*' => Http::response(['status' => 'ok'])]);
});

test('a story page lists Explore, the Dewey path and the story in JSON-LD, with this request\'s nonce', function () {
    $media = fullMedia();

    foreach ([null, User::factory()->create()] as $viewer) {
        $viewer && $this->actingAs($viewer);
        $response = $this->get(route('stories.show', $media->slug))->assertOk();
        preg_match("/script-src [^;]*'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $csp);
        $blocks = ldBlocks($response->getContent());

        expect($blocks)->toHaveCount(1)
            ->and($blocks[0]['nonce'])->toBe($csp[1])
            ->and($blocks[0]['data']['@type'])->toBe('BreadcrumbList')
            ->and(ldNames($blocks[0]))->toBe(['Explore the Library', '800 Literature', '810 American Literature', '813 American Fiction', 'Dune'])
            ->and(array_column($blocks[0]['data']['itemListElement'], 'position'))->toBe([1, 2, 3, 4, 5])
            ->and($blocks[0]['data']['itemListElement'][1]['item'])->toBe(route('explore.show', '800'))
            ->and($blocks[0]['data']['itemListElement'][3])->not->toHaveKey('item')
            ->and($blocks[0]['data']['itemListElement'][4])->not->toHaveKey('item');
    }
});

test('a story title with a closing script tag cannot break out of the JSON-LD', function () {
    $media = fullMedia();
    $media->update(['title' => '</script><script>alert(1)</script>']);

    $html = $this->actingAs(User::factory()->create())->get(route('stories.show', $media->fresh()->slug))->getContent();

    expect($html)->not->toContain('</script><script>alert(1)')
        ->and(ldNames(ldBlocks($html)[0]))->toContain('</script><script>alert(1)</script>');
});

test('a story with no public shelf has no trail', function () {
    $media = Media::factory()->create();

    expect(ldBlocks($this->get(route('stories.show', $media->slug))->assertOk()->getContent()))->toBe([]);
});

test('shelf and series pages have their trails', function () {
    $this->seed(DeweySeeder::class);
    $series = Series::factory()->create(['title' => 'Dune Chronicles']);
    $this->actingAs(User::factory()->create());

    $series_html = $this->get(route('series.show', $series->slug))->getContent();

    expect(ldNames(ldBlocks($this->get(route('explore.show', '813'))->getContent())[0]))->toBe(['Explore the Library', '800 Literature', '810 American Literature', '813 American Fiction'])
        ->and(ldNames(ldBlocks($series_html)[0]))->toBe(['Home', 'Dune Chronicles'])
        ->and(htmlQuery($series_html, '//nav[@aria-label="Breadcrumb"]//a[@href="'.route('home').'"]')->length)->toBe(1)
        ->and(htmlQuery($series_html, '//nav[@aria-label="Breadcrumb"]//*[@aria-current="page"][normalize-space()="Dune Chronicles"]')->length)->toBe(1);
});

test('only an admin page under a tab gets a trail: the tab, then the page', function () {
    $this->actingAs(User::factory()->admin()->create());
    $media = Media::factory()->create();

    $edit = $this->get(route('admin.media.edit', $media))->assertOk()->getContent();

    expect(ldNames(ldBlocks($edit)[0]))->toBe(['Media', 'Edit media'])
        ->and(htmlQuery($edit, '//main//nav[@aria-label="Breadcrumb"]//a[@href="'.route('admin.media.index').'"]')->length)->toBe(1)
        ->and(ldNames(ldBlocks($this->get(route('admin.models.compare'))->assertOk()->getContent())[0]))->toBe(['Models', 'Compare model versions']);

    foreach (['admin.index', 'admin.users', 'admin.media.index', 'admin.models', 'admin.settings'] as $name) {
        expect(ldBlocks($this->get(route($name))->assertOk()->getContent()))->toBe([], "{$name} has a trail");
    }
});

test('the admin trail follows the navigation config and is empty off it', function () {
    expect(AdminTrail::for('admin.media.edit', 'Edit media'))->toBe([['Media', route('admin.media.index')], ['Edit media', null]])
        ->and(AdminTrail::for('admin.models.compare'))->toBe([['Models', route('admin.models')], ['Models', null]])
        ->and(AdminTrail::for('admin.users', 'Users'))->toBe([])
        ->and(AdminTrail::for('admin.index'))->toBe([])
        ->and(AdminTrail::for('home'))->toBe([])
        ->and(AdminTrail::for(null))->toBe([]);
});
