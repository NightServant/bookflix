<?php

use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/*
 * The upload screen in a real browser: it passes the shared checks at both widths, a file picked through the native input shows its row, two files
 * picked at once each go up and are added, and a tiny PDF goes all the way (Livewire's temporary upload, receive(), then UploadContentSource)
 * into Your files, where Read opens the reader on it.
 */

/**
 * The browser-test server hands a multipart field named `files[]` to Laravel under that literal name, so Livewire's upload endpoint would see no
 * `files`. This puts them where PHP's own parser would, for the upload route only. A test harness shim; the app code is untouched.
 */
class FoldUploadedFilesShim
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->files->has('files[]')) {
            $request->files->set('files', Arr::wrap($request->files->get('files[]')));
            $request->files->remove('files[]');
        }

        return $next($request);
    }
}

beforeEach(function () {
    app('router')->prependMiddlewareToGroup('web', FoldUploadedFilesShim::class);
    Storage::fake(ContentSource::disk());
    Storage::fake('tmp-for-tests');

    $this->reader = User::factory()->create();
    $this->media = Media::factory()->novel()->create(['title' => 'The Open Book']);
    $this->actingAs($this->reader);
    $this->desktop = ['viewport' => ['width' => 1440, 'height' => 900]];
    $this->phone = ['viewport' => ['width' => 375, 'height' => 812]];

    // A PDF, not an EPUB: the browser-test server reads an upload body as text, so every byte above 0x7F turns into "?", which breaks a zip. A hand-written PDF is plain ASCII.
    $this->filePath = sys_get_temp_dir().'/alice-in-wonderland.pdf';
    file_put_contents($this->filePath, tinyPdf());

});

afterEach(fn () => @unlink($this->filePath));

/**
 * Puts two small PDFs on the file input at once, as a multi-file pick does, and fires its change event.
 */
function pickTwoPdfs(): string
{
    return <<<'JS'
        (() => {
            const pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
            const input = document.querySelector('#upload-file');
            const files = new DataTransfer();
            files.items.add(new File([pdf], 'first-notes.pdf', { type: 'application/pdf' }));
            files.items.add(new File([pdf], 'second-notes.pdf', { type: 'application/pdf' }));
            input.files = files.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            return true;
        })()
    JS;
}

test('the page passes the shared checks on a desktop and on a phone', function () {
    foreach ([$this->desktop, $this->phone] as $viewport) {
        visit(route('library.upload', ['story' => $this->media->slug]), $viewport)->wait(1)
            ->assertSee('Add your own file')->assertSee('Your files')->assertSee('Choose files')->assertSee('Up to 25 files at a time')
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->assertNoJavaScriptErrors()->assertNoConsoleLogs()->assertNoAccessibilityIssues(3);
    }
});

test('a file picked through the native input shows its row, and can be removed', function () {
    visit(route('library.upload'), $this->desktop)->wait(1)
        ->attach('#upload-file', $this->filePath)->wait(2)
        ->assertScript('document.querySelector("[data-upload-row][data-status=queued] p.truncate").textContent.trim()', 'alice-in-wonderland.pdf')
        ->assertScript('document.querySelector("[data-upload-row][data-status=queued] p.text-meta").textContent.trim().startsWith("PDF ·")', true)
        ->assertMissing('[data-upload-sending]')
        ->assertNoJavaScriptErrors()->assertNoConsoleLogs()->assertNoAccessibilityIssues(3)
        ->click('[data-upload-row] button[aria-label="Remove alice-in-wonderland.pdf"]')->wait(1)
        ->assertMissing('[data-upload-row]');
});

test('two files picked at once each get a row, and both are added to the story', function () {
    foreach ([$this->desktop, $this->phone] as $viewport) {
        ContentSource::query()->delete();

        visit(route('library.upload', ['story' => $this->media->slug]), $viewport)->wait(1)
            ->assertScript(pickTwoPdfs(), true)->wait(3)
            ->assertScript('document.querySelectorAll("[data-upload-row][data-status=queued]").length', 2)
            ->assertSee('first-notes.pdf')->assertSee('second-notes.pdf')
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->assertNoJavaScriptErrors()->assertNoConsoleLogs()->assertNoAccessibilityIssues(3)
            ->click('text=This is my own copy, and it has no DRM.')
            ->click('form[wire\:submit] button[type=submit]')->wait(3)
            ->assertSee('Added 2 files. Open them from their stories or from Your files.')
            ->assertScript('document.querySelectorAll("[data-upload-row][data-status=added]").length', 2)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
            ->assertNoJavaScriptErrors()->assertNoConsoleLogs();

        expect(ContentSource::query()->where('media_id', $this->media->id)->where('owner_user_id', $this->reader->id)->count())->toBe(2);
    }
});

test('a tiny PDF uploads end to end, shows in Your files, and Read opens it', function () {
    $page = visit(route('library.upload', ['story' => $this->media->slug]), $this->desktop)->wait(1)
        ->attach('#upload-file', $this->filePath)->wait(2)
        ->click('text=This is my own copy, and it has no DRM.')
        ->click('form[wire\:submit] button[type=submit]')->wait(2.5)
        ->assertSee('Added. Open it from the story or from Your files.')
        ->assertScript('document.querySelector("section[aria-labelledby=your-files] [data-file-group] li p").textContent.trim()', 'The Open Book')
        ->assertNoJavaScriptErrors()->assertNoConsoleLogs();

    $source = ContentSource::sole();
    expect($source->owner_user_id)->toBe($this->reader->id);

    $page->click('section[aria-labelledby=your-files] a[aria-label="Read The Open Book"]')->wait(1.5)
        ->assertScript('location.pathname', '/read/'.$this->media->slug)
        ->assertScript('new URLSearchParams(location.search).get("source")', (string) $source->id)
        ->assertNoJavaScriptErrors();
});

test('Change story moves a file in Your files to the story picked in the catalog', function () {
    $right = Media::factory()->novel()->create(['title' => 'The Right Book']);
    $source = ContentSource::factory()->for($this->media)->userOwned($this->reader)->ready()->create();

    visit(route('library.upload'), $this->desktop)->wait(1)
        ->click('button[aria-label="Change story of The Open Book"]')->wait(0.5)
        ->click('#move-'.$source->id.' input[role=combobox]')
        ->keys('#move-'.$source->id.' input[role=combobox]', str_split('Right'))->wait(1.5)
        ->click('#move-'.$source->id.' [role=option]:has-text("The Right Book")')->wait(0.3)
        ->assertNoAccessibilityIssues(3)
        ->click('#move-'.$source->id.' button:has-text("Move")')->wait(1.5)
        ->assertScript('document.querySelector("section[aria-labelledby=your-files] [data-file-group] li p").textContent.trim()', 'The Right Book')
        ->assertNoJavaScriptErrors()->assertNoConsoleLogs();

    expect($source->fresh()->media_id)->toBe($right->id);
});
