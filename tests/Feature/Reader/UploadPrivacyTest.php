<?php

use App\Enums\ContentFormat;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Reader\Cbz\CbzPageUrl;
use App\Reader\ContentUrl;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
 * A reader's own file is theirs alone (Task 7.9, Part I). Already covered elsewhere: the per-user quota and the owner's own stream URL refused to
 * another reader (UploadContentSourceTest), owner-only delete (UploadPageTest), the hosted signed-URL cases (StreamContentTest, PageRouteTest).
 * Here: every other way another reader might reach someone's upload, and that there is no way to make Bookflix fetch a file from a web address.
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Storage::fake(ContentSource::disk());

    $this->owner = User::factory()->create();
    $this->other = User::factory()->create();
    $this->media = Media::factory()->novel()->create();
    $this->upload = ContentSource::factory()->for($this->media)->userOwned($this->owner)->ready()->create(['format' => ContentFormat::Epub]);
});

test('another reader cannot open an upload through the reader URL, even naming its id', function () {
    $this->actingAs($this->other)->get(route('reader.show', ['slug' => $this->media->slug, 'source' => $this->upload->id]))
        ->assertRedirect(route('stories.show', $this->media->slug));

    // The owner, naming it, gets their file.
    $this->actingAs($this->owner)->get(route('reader.show', ['slug' => $this->media->slug, 'source' => $this->upload->id]))->assertOk();
});

test('the owner\'s signed stream URL used by someone else is refused, and by nobody signed in goes to sign in', function () {
    $url = ContentUrl::for($this->owner, $this->upload);

    $this->actingAs($this->other)->get($url)->assertForbidden();

    auth()->logout();

    $this->get($url)->assertRedirect(route('login'));
});

test('the owner\'s signed comic page URL used by someone else is refused', function () {
    $comic = ContentSource::factory()->for(Media::factory()->manga())->userOwned($this->owner)->cbz(3)->create();
    $url = CbzPageUrl::for($this->owner, $comic, 1);

    $this->actingAs($this->owner)->get($url)->assertOk();
    $this->actingAs($this->other)->get($url)->assertForbidden();
});

test('a story that only another reader uploaded to shows no Read button and no link to that file', function () {
    $html = Livewire::actingAs($this->other)->test('pages::stories.show', ['slug' => $this->media->slug])->html();

    expect($html)->not->toContain('data-test="read-action"')
        ->not->toContain('source='.$this->upload->id)
        ->not->toContain('Read your copy');
});

test('the locked source id on the reader page cannot be pointed at another reader\'s upload', function () {
    $hosted = ContentSource::factory()->for(Media::factory()->novel())->publicDomain()->verified()->ready()->create();

    expect(fn () => Livewire::actingAs($this->other)->test('pages::reader.show', ['slug' => $hosted->media->slug])->set('sourceId', $this->upload->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('another reader cannot rematch or delete an upload through the upload page', function () {
    $elsewhere = Media::factory()->novel()->create();

    Livewire::actingAs($this->other)->test('pages::library.upload')->call('rematch', $this->upload->id, $elsewhere->slug)->assertForbidden();
    Livewire::actingAs($this->other)->test('pages::library.upload')->call('delete', $this->upload->id)->assertForbidden();

    expect($this->upload->fresh())->not->toBeNull()->media_id->toBe($this->media->id);
});

test('another reader\'s upload is never listed in their Your files', function () {
    Livewire::actingAs($this->other)->test('pages::library.upload')
        ->assertDontSeeHtml('file-'.$this->upload->id)->assertSee('Nothing added yet.');
});

test('there is no way to import a file from a web address', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->uri().' '.$route->getName());

    expect($routes->filter(fn (string $line) => preg_match('#(library|upload|reader|read|settings)\S*\s?.*(import|from-url|fetch|remote|download-url)#i', $line))->all())->toBe([]);

    $html = Livewire::actingAs($this->owner)->test('pages::library.upload')->html();

    expect($html)->not->toContain('type="url"')->not->toMatch('/import from (a )?(url|link|address)/i');
});
