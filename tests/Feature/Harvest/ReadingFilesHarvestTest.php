<?php

use App\Harvest\Enums\RecordState;
use App\Harvest\Jobs\DownloadHarvestFile;
use App\Harvest\Jobs\PromoteRecord;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Harvest\HarvestTesting;

/*
 * Reading files lists what the harvester has waiting (Task 8.8, brief F5): ready files an admin verifies into the catalogue, and items whose licence
 * an admin decides, each with the source's own rights statement, the evidence link, the jurisdiction and an honest scan state.
 */

beforeEach(function () {
    HarvestTesting::useFakeAdapter();
});

test('the harvest section is hidden while the harvester is off', function () {
    config(['bookflix.harvest.enabled' => false]);
    HarvestTesting::harvested('Frankenstein');

    Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->assertOk()->assertDontSeeHtml('data-section="harvest-ready"')->assertDontSee('Frankenstein');
});

test('while the harvester is off a crafted harvest step is refused and changes nothing', function (string $action) {
    config(['bookflix.harvest.enabled' => false]);
    Bus::fake();
    $record = $action === 'verifyHarvested' ? HarvestTesting::harvested('Frankenstein') : HarvestTesting::review();
    $state = $record->state;
    $decision = $record->evidence()->value('decision');

    Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->call($action, $record->id)->assertNotFound();

    expect($record->fresh()->state)->toBe($state)
        ->and($record->evidence()->value('decision'))->toBe($decision);
    Bus::assertNothingDispatched();
})->with(['verifyHarvested', 'allowDownload', 'rejectHarvested']);

test('ready items show licence evidence, jurisdiction and a not-scanned badge, and Verify promotes', function () {
    Bus::fake([PromoteRecord::class]);
    $record = HarvestTesting::harvested('Frankenstein');
    $admin = User::factory()->admin()->create();

    $page = Livewire::actingAs($admin)->test('pages::admin.content.index')
        ->assertSeeHtml('data-section="harvest-ready"')
        ->assertSeeHtml('data-test="harvest-'.$record->id.'"')
        ->assertSee('Frankenstein')->assertSee('Ada Example')->assertSee('Public domain in the USA.')->assertSee('Not scanned')->assertSee('US')
        ->assertSee($record->source->name)->assertSee('EPUB');

    $html = $page->html();
    expect(htmlQuery($html, '//*[@data-test="harvest-'.$record->id.'"]//a[@href="https://library.example/rights/'.$record->external_id.'"][@rel="noopener noreferrer"][@target="_blank"]')->length)->toBe(1);

    $page->call('verifyHarvested', $record->id)->assertDispatched('toast-show');

    Bus::assertDispatched(PromoteRecord::class, fn (PromoteRecord $job) => $job->rawRecordId === $record->id && $job->adminId === $admin->id);
});

test('a scanned file says so, and an evidence link that is not https is not a link', function () {
    $record = HarvestTesting::harvested('Frankenstein');
    $record->file->update(['scan_status' => 'clean', 'scanned_at' => now()]);
    $record->evidence->update(['evidence_url' => 'http://library.example/rights/1']);

    $html = Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->assertSee('Scanned clean')->assertDontSee('Not scanned')->html();

    expect(htmlQuery($html, '//*[@data-test="harvest-'.$record->id.'"]//a')->length)->toBe(0);
});

test('review items can be allowed or rejected, and a reader cannot', function () {
    Bus::fake([DownloadHarvestFile::class]);
    $allowed = HarvestTesting::review('Unclear Rights');
    $rejected = HarvestTesting::review('Doubtful Rights');

    Livewire::actingAs(User::factory()->create())->test('pages::admin.content.index')->assertForbidden();

    Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->assertSee('Unclear Rights')->assertSee('Licensed to the public, see page')->assertSee('Licence to review')
        ->call('allowDownload', $allowed->id)
        ->call('rejectHarvested', $rejected->id)
        ->assertDontSee('Doubtful Rights');

    expect($allowed->fresh()->state)->toBe(RecordState::Queued)->and($rejected->fresh()->state)->toBe(RecordState::Blocked);
    Bus::assertDispatched(DownloadHarvestFile::class, fn (DownloadHarvestFile $job) => $job->rawRecordId === $allowed->id);
});

test('a step that is no longer possible is refused with its reason and changes nothing', function () {
    Bus::fake();
    $record = HarvestTesting::harvested('Frankenstein', RecordState::Quarantined);
    $review = HarvestTesting::review();

    Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->call('verifyHarvested', $record->id)
        ->assertDispatched('toast-show', fn (string $name, array $params) => ($params['slots']['text'] ?? null) === 'This harvested item is no longer ready to add.')
        ->call('rejectHarvested', $record->id)
        ->assertDispatched('toast-show', fn (string $name, array $params) => ($params['slots']['text'] ?? null) === 'This harvested item is no longer waiting for a decision.')
        ->call('verifyHarvested', 999999)
        ->assertOk();

    expect($review->fresh()->state)->toBe(RecordState::NeedsReview)->and($record->fresh()->state)->toBe(RecordState::Quarantined);
    Bus::assertNothingDispatched();
});

test('the screen says when nothing harvested is waiting', function () {
    Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->assertSeeHtml('data-section="harvest-ready"')->assertSee('Nothing harvested is waiting');
});

test('with the harvest database unreachable the page still loads and says so', function () {
    config(['database.connections.harvest.database' => 'does_not_exist']);
    DB::purge('harvest');

    Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->assertOk()->assertSee('The harvest database could not be reached.')->assertSee('Reading files');
})->after(fn () => DB::purge('harvest'));

test('with the harvester elsewhere, the screen reads it over its api', function () {
    config(['bookflix.harvest.api_url' => 'https://harvest.example.test/internal/harvest', 'bookflix.harvest.service_token' => 'right-token-value-0123456789']);
    Http::fake(['harvest.example.test/internal/harvest/ready' => Http::response(['ready' => [[
        'record_id' => 41, 'title' => 'Carmilla', 'creators' => ['Sheridan Le Fanu'], 'source' => 'Project Gutenberg', 'format' => 'epub', 'bytes' => 2048,
        'sha256' => str_repeat('a', 64), 'scan_status' => 'not_scanned', 'license' => 'Public domain in the USA.', 'rights_statement' => 'Public domain in the USA.',
        'evidence_url' => 'https://www.gutenberg.org/cache/epub/10007/pg10007.rdf', 'jurisdiction' => 'US', 'auto_assessment' => 'allowed',
    ]], 'review' => []])]);

    Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
        ->assertSee('Carmilla')->assertSee('Sheridan Le Fanu')->assertSee('Not scanned')->assertSeeHtml('data-test="harvest-41"');
});
