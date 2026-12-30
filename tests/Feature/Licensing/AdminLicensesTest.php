<?php

use App\Licensing\LicenseGate;
use App\Models\ContentLicense;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('licenses');
    Storage::fake(ContentSource::disk());
    $this->admin = User::factory()->admin()->create();
    $this->media = Media::factory()->create(['title' => 'Covered Tale']);
    $this->page = fn () => Livewire::actingAs($this->admin)->test('pages::admin.licenses.index');
    $this->valid = ['licensor' => 'Example Studio', 'worldwide' => false, 'territories' => 'jp, kr', 'startsOn' => '2026-01-01', 'endsOn' => '2027-06-01', 'mediaIds' => [$this->media->id]];
});

test('an admin records a licence with its covered stories and a private agreement file', function () {
    ($this->page)()->call('create')->set($this->valid)->set('revenueTerms', 'Per the signed agreement.')
        ->set('agreement', UploadedFile::fake()->createWithContent('agreement.pdf', tinyPdf()))
        ->call('save')->assertHasNoErrors()->assertSee('Example Studio')->assertSee('Japan, South Korea')->assertDontSee('Per the signed agreement.');

    $license = ContentLicense::sole();

    expect($license->territories)->toBe(['JP', 'KR'])
        ->and($license->approved_by)->toBe($this->admin->id)->and($license->approved_at)->not->toBeNull()
        ->and($license->revenue_terms)->toBe('Per the signed agreement.')
        ->and($license->media->modelKeys())->toBe([$this->media->id])
        ->and($license->agreement_path)->toStartWith('agreements/')->toEndWith('.pdf');
    Storage::disk('licenses')->assertExists($license->agreement_path);
});

test('a worldwide licence keeps no list of countries', function () {
    ($this->page)()->call('create')->set([...$this->valid, 'worldwide' => true])->call('save')->assertHasNoErrors()->assertSee('Worldwide');

    expect(ContentLicense::sole())->worldwide->toBeTrue()->territories->toBe([]);
});

test('what is missing or wrong is refused and nothing is kept', function (array $set, string $field) {
    ($this->page)()->call('create')->set([...$this->valid, ...$set])->call('save')->assertHasErrors($field);

    expect(ContentLicense::count())->toBe(0)->and(Storage::disk('licenses')->allFiles())->toBe([]);
})->with([
    'no licensor' => [['licensor' => ''], 'licensor'],
    'bad code' => [['territories' => 'JP, XX'], 'territories'],
    'nowhere' => [['territories' => ' , '], 'territories'],
    'dates reversed' => [['startsOn' => '2027-01-01', 'endsOn' => '2026-01-01'], 'endsOn'],
    'no story' => [['mediaIds' => []], 'mediaIds'],
    'a story that is not there' => [['mediaIds' => [999999]], 'mediaIds'],
    'unknown rights' => [['rights' => 'everything'], 'rights'],
]);

test('an agreement that is not a PDF is refused, whatever it is called', function () {
    ($this->page)()->call('create')->set($this->valid)->set('agreement', UploadedFile::fake()->createWithContent('agreement.pdf', '<?php echo 1;'))
        ->call('save')->assertHasErrors('agreement');

    expect(ContentLicense::count())->toBe(0);
});

test('a licence can be corrected, and a later end date asks for its warning again', function () {
    $license = licenseFor($this->media, ['ends_on' => today()->subDay(), 'agreement_path' => 'agreements/a.pdf', 'expiry_warned_at' => now()->subMonth(), 'expired_handled_at' => now()]);

    ($this->page)()->call('edit', $license->id)->assertSet('licensor', 'Example Studio')->assertSet('mediaIds', [$this->media->id])
        ->set('endsOn', today()->addYear()->toDateString())->call('save')->assertHasNoErrors();

    expect($license->fresh())->ends_on->toDateString()->toBe(today()->addYear()->toDateString())
        ->expiry_warned_at->toBeNull()->expired_handled_at->toBeNull()
        ->agreement_path->toBe('agreements/a.pdf');
});

test('a story taken off its only licence closes its file, and one still covered elsewhere stays open', function () {
    [$source, $media] = licensedSource();
    [$kept, $other] = licensedSource();
    $license = $media->licenses()->first();
    $license->media()->attach([$other->id, $this->media->id]);

    ($this->page)()->call('edit', $license->id)->set('mediaIds', [$this->media->id])->call('save')->assertHasNoErrors();

    expect($source->fresh()->isVerified())->toBeFalse()->and($kept->fresh()->isVerified())->toBeTrue();
});

test('stories are found by title for the licence, each added once', function () {
    ($this->page)()->call('create')->set('storySearch', 'covered')->assertSee('Covered Tale')
        ->call('addStory', $this->media->id)->call('addStory', $this->media->id)->assertSet('mediaIds', [$this->media->id])
        ->call('removeStory', $this->media->id)->assertSet('mediaIds', []);
});

test('the list is filtered by state and searched by licensor', function () {
    licenseFor($this->media, ['licensor' => 'Running House']);
    licenseFor($this->media, ['licensor' => 'Closing House', 'ends_on' => today()->addDays(5)]);
    licenseFor($this->media, ['licensor' => 'Ended House', 'ends_on' => today()->subDay()]);
    licenseFor($this->media, ['licensor' => 'Later House', 'starts_on' => today()->addWeek()]);

    ($this->page)()->assertSee(['Running House', 'Closing House', 'Ended House', 'Later House'])
        ->set('status', 'expiring')->assertSee('Closing House')->assertDontSee(['Running House', 'Ended House'])
        ->set('status', 'expired')->assertSee('Ended House')->assertDontSee('Closing House')
        ->set('status', 'active')->assertSee(['Running House', 'Closing House'])->assertDontSee(['Ended House', 'Later House'])
        ->set('status', '')->set('search', 'later')->assertSee('Later House')->assertDontSee('Running House');
});

test('an admin uploads the file of a covered story from the page', function () {
    $license = licenseFor($this->media);

    ($this->page)()->call('openUpload', $license->id)->assertSee('Covered Tale')
        ->set('uploadStory', $this->media->id)->set('file', UploadedFile::fake()->createWithContent('tale.epub', tinyEpub()))
        ->call('uploadFile')->assertHasNoErrors();

    $source = ContentSource::sole();
    expect($source->media_id)->toBe($this->media->id)->and(app(LicenseGate::class)->allows($source, null))->toBeTrue();

    ($this->page)()->call('openUpload', $license->id)->set('uploadStory', $this->media->id)
        ->set('file', UploadedFile::fake()->createWithContent('tale.epub', 'not a book'))->call('uploadFile')->assertHasErrors('file');
    expect(ContentSource::count())->toBe(1);
});

test('the agreement opens only through a signed address made for the admin who asks', function () {
    $license = ContentLicense::factory()->create(['agreement_path' => 'agreements/b.pdf']);
    Storage::disk('licenses')->put('agreements/b.pdf', '%PDF-1.4');
    $url = $license->agreementUrl($this->admin);

    $this->actingAs($this->admin)->get(route('admin.licenses.agreement', $license))->assertForbidden(); // unsigned
    $response = $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertDownload("licence-{$license->id}-agreement.pdf");
    expect($response->headers->get('Cache-Control'))->toContain('no-store')->and($response->streamedContent())->toBe('%PDF-1.4');

    $this->actingAs(User::factory()->admin()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create())->get(URL::signedRoute('admin.licenses.agreement', ['license' => $license, 'user' => $this->admin->id], absolute: false))->assertForbidden();

    $this->travel(11)->minutes();
    $this->actingAs($this->admin)->get($url)->assertForbidden();

    Storage::disk('licenses')->delete('agreements/b.pdf');
    $this->actingAs($this->admin)->get($license->agreementUrl($this->admin))->assertNotFound();
});

test('an admin who lost the role can do nothing on a page still open', function (string $action, array $with) {
    $license = licenseFor($this->media);
    $page = ($this->page)();
    $this->admin->forceFill(['is_admin' => false])->save();

    $page->call($action, ...array_map(fn ($value) => $value === 'license' ? $license->id : $value, $with))->assertForbidden();
})->with([
    'save' => ['save', []],
    'edit' => ['edit', ['license']],
    'upload' => ['uploadFile', []],
]);
