<?php

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\Creator;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The upload screen (`library.upload`): who may open it, the story picker (the mature gate holds), a file through Livewire's temporary upload into
 * a row and then UploadContentSource, the refusals it shows where they belong, Your files with the quota, and deleting only your own. The batch
 * flow itself (matching, several files, quota mid-batch) is in BulkUploadTest.
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Storage::fake(ContentSource::disk());

    $this->reader = User::factory()->create();
    $this->media = Media::factory()->novel()->create(['title' => 'The Open Book']);
    $this->upload = fn () => Livewire::actingAs($this->reader)->test('pages::library.upload');
    // One file up through Livewire's temporary upload, then taken by the page, as resources/js/upload.js does.
    $this->send = fn ($page, string $name, ?string $bytes = null) => $page->set('incoming', UploadedFile::fake()->createWithContent($name, $bytes ?? tinyEpub()))->call('receive');
});

describe('access', function () {
    test('a reader gets the page', function () {
        $this->actingAs($this->reader)->get(route('library.upload'))->assertOk()->assertSee('Add your own file')->assertSee('Your files');
    });

    test('a guest is sent to sign in', function () {
        $this->get(route('library.upload'))->assertRedirect(route('login'));
    });

    test('an admin is sent to the admin side', function () {
        $this->actingAs(User::factory()->admin()->create())->get(route('library.upload'))->assertRedirect(route('admin.index'));
    });

    test('the library page links to it', function () {
        $this->actingAs($this->reader)->get(route('library.index'))->assertSee(route('library.upload'), false);
    });
});

describe('the story', function () {
    test('?story= preselects a visible story', function () {
        $this->actingAs($this->reader)->get(route('library.upload', ['story' => $this->media->slug]))->assertOk();

        Livewire::withQueryParams(['story' => $this->media->slug])->actingAs($this->reader)->test('pages::library.upload')->assertSet('story', $this->media->slug);
    });

    test('an unknown or hidden story in the link is ignored', function () {
        $mature = matureStory();

        Livewire::withQueryParams(['story' => $mature->slug])->actingAs($this->reader)->test('pages::library.upload')->assertSet('story', '');
        Livewire::withQueryParams(['story' => 'nope'])->actingAs($this->reader)->test('pages::library.upload')->assertSet('story', '');
    });

    test('the picker lists visible stories only', function () {
        $mature = matureStory('Hidden Tale');

        $stories = ($this->upload)()->instance()->stories();

        expect($stories)->toHaveKey($this->media->slug)->not->toHaveKey($mature->slug);
    });

    test('typing searches the whole catalog by title or creator, beyond the default list', function () {
        Media::factory()->novel()->count(60)->sequence(fn ($sequence) => ['title' => sprintf('Aaa %03d', $sequence->index)])->create();
        $cave = Media::factory()->novel()->create(['title' => 'The Cave Girl']);
        $other = Media::factory()->novel()->create(['title' => 'Zzz Plain']);
        $other->creators()->attach(Creator::factory()->create(['name' => 'Edgar Rice Burroughs']), ['role' => 'author', 'position' => 0]);

        $page = ($this->upload)();

        expect($page->instance()->stories())->not->toHaveKey($cave->slug)->and(count($page->instance()->stories()))->toBe(50);

        $page->set('storySearch', 'cave girl');
        expect(array_keys($page->instance()->stories()))->toBe([$cave->slug]);

        $page->set('storySearch', 'rice burr');
        expect(array_keys($page->instance()->stories()))->toBe([$other->slug]);

        $page->set('storySearch', '%_');
        expect($page->instance()->stories())->toBeEmpty();
    });

    test('a story behind the mature gate cannot be chosen for a file', function () {
        $mature = matureStory();
        // A PDF that names no story, so nothing is picked for it.
        $page = ($this->send)(($this->upload)(), 'notes.pdf', tinyPdf());
        $id = $page->get('rows')[0]['id'];

        $page->call('setRowStory', $id, $mature->slug)->assertSee('Choose a story from the catalog.')->assertSet("picks.{$id}", '')
            ->set('own', true)->call('save')->assertSee('Choose the story this file belongs to.');

        expect(ContentSource::count())->toBe(0);
    });
});

describe('uploading', function () {
    test('a valid EPUB becomes the reader\'s own source for the chosen story, and is listed', function () {
        $page = ($this->send)(($this->upload)(), 'mine.epub');

        $page->call('setRowStory', $page->get('rows')[0]['id'], $this->media->slug)->set('own', true)->call('save')
            ->assertHasNoErrors()->assertSee('Added. Open it from the story or from Your files.')->assertSet('own', false)->assertSet('queued', [])
            ->assertSeeHtml('data-status="added"')->assertSee('The Open Book')->assertSee('EPUB');

        $source = ContentSource::sole();
        expect($source->media_id)->toBe($this->media->id)->and($source->owner_user_id)->toBe($this->reader->id)->and($source->access_type)->toBe(AccessType::UserOwned);
    });

    test('the ownership box is required', function () {
        $page = ($this->send)(($this->upload)(), 'book.epub');

        $page->call('setRowStory', $page->get('rows')[0]['id'], $this->media->slug)->call('save')
            ->assertHasErrors(['own' => 'accepted'])->assertSee('Confirm that this is your own copy.');

        expect(ContentSource::count())->toBe(0);
    });

    test('a story must be chosen', function () {
        ($this->send)(($this->upload)(), 'notes.pdf', tinyPdf())->set('own', true)->call('save')
            ->assertSee('Choose the story this file belongs to.')->assertSeeHtml('data-status="queued"');

        expect(ContentSource::count())->toBe(0);
    });

    test('a file must be chosen', function () {
        ($this->upload)()->set('own', true)->call('save')->assertHasErrors('file')->assertSee('Choose a file to add.')->assertSeeHtml('id="upload-file-error"');
    });

    test('a refused file shows the action\'s message on its row', function () {
        $page = ($this->send)(($this->upload)(), 'book.epub', '<html>not a book</html>');

        $page->call('setRowStory', $page->get('rows')[0]['id'], $this->media->slug)->set('own', true)->call('save')
            ->assertSeeHtml('data-status="error"')->assertSee('This file is not a supported book. Use EPUB, MOBI, AZW3, FB2, PDF, CBZ or CBR.')->assertSeeHtml('role="alert"');

        expect(ContentSource::count())->toBe(0);
    });

    test('a received file shows its name, type from the extension and size, and can be removed', function () {
        $page = ($this->send)(($this->upload)(), 'alice.epub');

        $page->assertSee('alice.epub')->assertSeeHtml('data-upload-row')->assertSee('EPUB ·')->assertSeeHtml('aria-label="Remove alice.epub"')
            ->call('removeRow', $page->get('rows')[0]['id'])->assertSet('rows', [])->assertSet('queued', [])->assertDontSee('alice.epub');
    });
});

describe('what it says about this server', function () {
    test('the caps line comes from config and mentions CBR only when it can be unpacked', function (string $tool, bool $available) {
        config()->set('bookflix.reader.cbr.unar_path', $tool);
        config()->set('bookflix.reader.cbr.bsdtar_path', $tool);

        $html = ($this->upload)()->html();

        expect($html)->toContain('EPUB up to 100 MB')->toContain('MOBI up to 100 MB')->toContain('FB2 up to 50 MB')->toContain('PDF up to 200 MB')
            ->toContain('accept=".epub,.mobi,.azw3,.fb2,.pdf,.cbz');

        if ($available) {
            expect($html)->toContain('CBZ or CBR up to 500 MB')->toContain('.cbr');
        } else {
            expect($html)->toContain('CBZ up to 500 MB')->not->toContain('CBR')->not->toContain('.cbr');
        }
    })->with([
        'a tool is installed' => ['/bin/sh', true],
        'no tool is installed' => ['/nonexistent/unpacker', false],
    ]);
});

describe('your files', function () {
    test('the quota numbers and the rows render', function () {
        ContentSource::factory()->for($this->media)->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id, 'byte_size' => 38 * 1048576]);

        ($this->upload)()->assertSee('38 MB of 2 GB used')->assertSee('The Open Book')->assertSeeHtml('aria-valuemax="100"')->assertSeeHtml('aria-valuenow="2"')
            ->assertSee('Up to 50 uploads an hour.');
    });

    test('another reader\'s files are not listed, and a Read link opens the reader on that source', function () {
        $mine = ContentSource::factory()->for($this->media)->ready()->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id]);
        $other = Media::factory()->novel()->create(['title' => 'Somebody Else']);
        ContentSource::factory()->for($other)->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => User::factory()->create()->id]);

        ($this->upload)()->assertSeeHtml('aria-label="Read The Open Book"')->assertDontSeeHtml('aria-label="Read Somebody Else"')->assertDontSeeHtml('aria-label="Delete Somebody Else"')->assertSeeHtml(e(route('reader.show', ['slug' => $this->media->slug, 'source' => $mine->id])));
    });

    test('deleting removes the source and its file', function () {
        $source = ContentSource::factory()->for($this->media)->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id, 'storage_path' => 'content/1/x.epub']);
        Storage::disk(ContentSource::disk())->put($source->storage_path, 'x');

        ($this->upload)()->call('delete', $source->id)->assertDontSeeHtml('aria-label="Delete The Open Book"');

        expect(ContentSource::find($source->id))->toBeNull();
        Storage::disk(ContentSource::disk())->assertMissing($source->storage_path);
    });

    test('a file of a story deleted since is listed as Story removed, with Delete and no Read link, and can be deleted', function () {
        $source = ContentSource::factory()->for($this->media)->ready()->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $this->reader->id, 'storage_path' => 'content/1/x.epub']);
        Storage::disk(ContentSource::disk())->put($source->storage_path, 'x');
        $this->media->delete();

        $page = ($this->upload)()->assertOk()->assertSee('Story removed')->assertSeeHtml('aria-label="Delete Story removed"')->assertDontSeeHtml('aria-label="Read Story removed"');

        expect($page->html())->not->toContain('/read/');

        $page->call('delete', $source->id);

        expect(ContentSource::find($source->id))->toBeNull();
        Storage::disk(ContentSource::disk())->assertMissing($source->storage_path);
    });

    test('only the owner can delete a file', function () {
        $source = ContentSource::factory()->for($this->media)->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => User::factory()->create()->id]);
        $public = ContentSource::factory()->for($this->media)->publicDomain()->verified()->ready()->create();

        ($this->upload)()->call('delete', $source->id)->assertForbidden();
        ($this->upload)()->call('delete', $public->id)->assertForbidden();

        expect(ContentSource::find($source->id))->not->toBeNull()->and(ContentSource::find($public->id))->not->toBeNull();
    });
});

test('Livewire\'s temporary uploads never use a public disk', function () {
    $name = config('livewire.temporary_file_upload.disk');
    $disk = config("filesystems.disks.{$name}");

    expect($name)->toBe('local')
        ->and($name)->not->toBe('public')
        ->and($disk['visibility'] ?? 'private')->not->toBe('public')
        ->and($disk['root'] ?? '')->not->toContain('public')
        ->and(config('livewire.temporary_file_upload.rules'))->toContain('max:'.(500 * 1024))
        ->and(config('livewire.temporary_file_upload.max_upload_time'))->toBe(30);
});
