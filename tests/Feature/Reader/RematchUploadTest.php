<?php

use App\Actions\Reader\RematchUpload;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\ReadingProgress;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Change story (Task 7.8): an owner moves their own upload to the story it really is; their place in the old story stays there.
 */

beforeEach(function () {
    Storage::fake(ContentSource::disk());

    $this->reader = User::factory()->create();
    $this->from = Media::factory()->novel()->create(['title' => 'The Wrong Book']);
    $this->to = Media::factory()->novel()->create(['title' => 'The Right Book']);
    $this->source = ContentSource::factory()->for($this->from)->userOwned($this->reader)->ready()->create();
});

test('an owner moves an upload to another visible story and their reading place stays on the old one', function () {
    $progress = ReadingProgress::create(['user_id' => $this->reader->id, 'media_id' => $this->from->id, 'content_source_id' => $this->source->id, 'locator' => ['fraction' => 0.4], 'percent' => 40, 'last_read_at' => now()]);

    app(RematchUpload::class)->handle($this->reader, $this->source, $this->to);

    expect($this->source->fresh()->media_id)->toBe($this->to->id)
        ->and(ReadingProgress::query()->where('user_id', $this->reader->id)->where('media_id', $this->from->id)->sole())
        ->percent->toEqual(40)->content_source_id->toBeNull()
        ->and(ReadingProgress::query()->where('media_id', $this->to->id)->exists())->toBeFalse()
        ->and($progress->exists)->toBeTrue();
});

test('another reader cannot rematch it (403) and a story they may not see is refused', function () {
    $other = User::factory()->create();

    expect(fn () => app(RematchUpload::class)->handle($other, $this->source, $this->to))->toThrow(AuthorizationException::class);

    Livewire::actingAs($other)->test('pages::library.upload')->call('rematch', $this->source->id, $this->to->slug)->assertForbidden();

    expect(fn () => app(RematchUpload::class)->handle($this->reader, $this->source, matureStory()))->toThrow(ValidationException::class)
        ->and($this->source->fresh()->media_id)->toBe($this->from->id);
});

test('a public file is never moved by a reader, and a deleted story is refused', function () {
    $public = ContentSource::factory()->for($this->from)->publicDomain()->verified()->ready()->create();

    expect(fn () => app(RematchUpload::class)->handle($this->reader, $public, $this->to))->toThrow(AuthorizationException::class);

    $this->to->delete();

    expect(fn () => app(RematchUpload::class)->handle($this->reader, $this->source, $this->to))->toThrow(ValidationException::class)
        ->and($this->source->fresh()->media_id)->toBe($this->from->id);
});

test('moving a file to the story it is already on changes nothing', function () {
    $progress = ReadingProgress::create(['user_id' => $this->reader->id, 'media_id' => $this->from->id, 'content_source_id' => $this->source->id, 'percent' => 10, 'last_read_at' => now()]);

    app(RematchUpload::class)->handle($this->reader, $this->source, $this->from);

    expect(ReadingProgress::query()->where('user_id', $this->reader->id)->sole()->content_source_id)->toBe($this->source->id)
        ->and($progress->exists)->toBeTrue();
});
